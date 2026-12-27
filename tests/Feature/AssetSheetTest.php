<?php

namespace Tests\Feature;

use App\Enums\ConfigurationSource;
use App\Enums\PhotoMoment;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Services\AssetConfigurationService;
use App\Services\AssetSheetService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssetSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = $this->adminUser();
    }

    private function photo(Asset $asset, array $attributes): AssetPhoto
    {
        $path = UploadedFile::fake()->image('foto.jpg', 1600, 1200)->store('asset-photos/'.$asset->id, 'local');

        return AssetPhoto::factory()->create($attributes + ['asset_id' => $asset->id, 'url' => $path, 'user_id' => $this->admin->id]);
    }

    public function test_sheet_brings_only_what_is_valid(): void
    {
        $asset = Asset::factory()->create(['type' => 'COMPUTADOR', 'name' => 'Desktop da ficha', 'patrimony_number' => '112233']);
        $service = app(AssetConfigurationService::class);
        $service->record($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], now()->subYear()->toDateString(), $this->admin);
        $survey = $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['VIDEO' => 'GT 730'], now()->subMonth()->toDateString(), $this->admin)->first();
        $wrong = $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['PROCESSADOR' => 'Engano'], now()->subMonth()->toDateString(), $this->admin)->first();

        $valid = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true, 'description' => 'Upgrade que vale', 'cost' => 250]);
        $service->record($asset, ConfigurationSource::UPGRADE, ['MEMORIA' => '16 GB'], now()->toDateString(), $this->admin, $valid->id);
        $annulled = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true, 'description' => 'Upgrade anulado']);

        $shown = [
            $this->photo($asset, ['moment' => PhotoMoment::DEPOIS, 'maintenance_record_id' => $valid->id]),
            $this->photo($asset, ['moment' => PhotoMoment::ENCONTRADO, 'asset_configuration_change_id' => $survey->id]),
        ];
        $this->photo($asset, ['moment' => PhotoMoment::DEPOIS, 'maintenance_record_id' => $annulled->id]);
        $this->photo($asset, ['moment' => PhotoMoment::ENCONTRADO, 'asset_configuration_change_id' => $wrong->id]);
        $this->photo($asset, ['moment' => PhotoMoment::ANTES, 'maintenance_record_id' => $valid->id])->annul($this->admin, 'errada');
        $this->photo($asset, []);

        $annulled->annul($this->admin, 'engano');
        $service->annul($wrong, $this->admin, 'engano');

        $data = app(AssetSheetService::class)->data($asset->fresh());

        $this->assertSame([$valid->id], $data['upgrades']->pluck('id')->all());
        $this->assertSame(['GT 730'], $data['surveys']->map(fn ($line) => $line['change']->value)->all());
        $this->assertSame(array_column($shown, 'id'), array_map(fn ($item) => $item['photo']->id, $data['photos']));
        $this->assertStringStartsWith('data:image/jpeg;base64,', $data['photos'][0]['image']);

        $html = view('reports.pdf.asset-sheet', $data)->render();

        foreach (['Desktop da ficha', '112233', 'Upgrade que vale', '8 GB <span style="font-family: \'DejaVu Sans\';">&rarr;</span> 16 GB', 'GT 730', 'R$ 250,00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $this->assertStringNotContainsString('Upgrade anulado', $html);
        $this->assertStringNotContainsString('Engano', $html);
    }

    public function test_survey_photo_stays_while_any_line_of_that_survey_is_valid(): void
    {
        $asset = Asset::factory()->create(['type' => 'COMPUTADOR']);
        $service = app(AssetConfigurationService::class);
        $date = now()->toDateString();
        [$memory, $video] = $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '16 GB', 'VIDEO' => 'GT 730'], $date, $this->admin)->all();
        // Outro levantamento, mesmo dia e autor: continuar válido não segura a foto do primeiro.
        $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['PROCESSADOR' => 'i5'], $date, $this->admin);
        $photo = $this->photo($asset, ['moment' => PhotoMoment::ENCONTRADO, 'asset_configuration_change_id' => $memory->id]);
        $shown = fn () => array_map(fn ($item) => $item['photo']->id, app(AssetSheetService::class)->data($asset->fresh())['photos']);

        $service->annul($memory, $this->admin, 'engano');
        $this->assertSame([$photo->id], $shown());

        $service->annul($video, $this->admin, 'engano');
        $this->assertSame([], $shown());
    }

    public function test_sheet_shows_the_common_photos_of_any_asset_with_the_main_one_first(): void
    {
        $asset = Asset::factory()->create(['type' => 'OUTRO']);
        $second = $this->photo($asset, ['is_primary' => false, 'caption' => 'Vista de trás']);
        $main = $this->photo($asset, ['is_primary' => true]);
        $evidence = $this->photo($asset, ['moment' => PhotoMoment::ENCONTRADO]);

        $data = app(AssetSheetService::class)->data($asset);
        $ids = fn (string $key) => array_map(fn ($item) => $item['photo']->id, $data[$key]);

        $this->assertSame([$main->id, $second->id], $ids('itemPhotos'));
        $this->assertSame([$evidence->id], $ids('photos'));

        $html = view('reports.pdf.asset-sheet', $data + ['title' => 'Ficha do Ativo'])->render();
        $this->assertStringContainsString('Fotos do item', $html);
        $this->assertStringContainsString('Ficha do Ativo', $html);
        $this->assertStringContainsString('Vista de trás', $html);
        $this->assertSame(3, substr_count($html, 'data:image/jpeg;base64,'));
    }

    public function test_missing_file_does_not_break_the_sheet(): void
    {
        $asset = Asset::factory()->create(['type' => 'COMPUTADOR']);
        AssetPhoto::factory()->create(['asset_id' => $asset->id, 'url' => 'asset-photos/sumiu.jpg', 'moment' => PhotoMoment::ENCONTRADO]);

        $response = $this->actingAs($this->admin)->get(route('assets.sheet', $asset))->assertOk();

        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_sheet_requires_permission_to_view_assets(): void
    {
        $asset = Asset::factory()->create(['type' => 'MONITOR']);
        $this->seed(RolesAndPermissionsSeeder::class);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('assets.view');

        $this->get(route('assets.sheet', $asset))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('assets.sheet', $asset))->assertForbidden();
        $this->actingAs($viewer)->get(route('assets.sheet', $asset))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($viewer)->get('/assets/999999/sheet')->assertNotFound();
    }
}
