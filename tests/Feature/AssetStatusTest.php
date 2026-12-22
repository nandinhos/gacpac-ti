<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Assets\Create;
use App\Livewire\Assets\Edit;
use App\Livewire\Assets\Index as AssetsIndex;
use App\Livewire\Custody\Create as CustodyCreate;
use App\Livewire\Custody\Index;
use App\Livewire\Dashboard;
use App\Livewire\Reports\Index as ReportsIndex;
use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\Sector;
use App\Models\User;
use Database\Seeders\AssetSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\CustodyLogSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MaintenanceRecordSeeder;
use Database\Seeders\SectorSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AssetStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_api_rejects_status_outside_the_enum(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/assets', [
            'name' => 'Notebook Dell',
            'qr_code' => 'QR001',
            'category_id' => Category::factory()->create()->id,
            'sector_id' => Sector::factory()->create()->id,
            'status' => 'Disponível',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $asset = Asset::factory()->create(['status' => AssetStatus::DISPONIVEL]);

        $this->putJson("/api/assets/{$asset->id}", ['status' => 'Em Uso'])
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }

    public function test_asset_forms_offer_every_status_and_reject_others(): void
    {
        $this->actingAs($this->admin);
        $asset = Asset::factory()->create(['status' => AssetStatus::EXTRAVIADO]);

        Livewire::test(Create::class)
            ->assertViewHas('statuses', AssetStatus::cases())
            ->set('status', 'Em Uso')
            ->call('save')
            ->assertHasErrors('status');

        Livewire::test(Edit::class, ['asset' => $asset])
            ->assertViewHas('statuses', AssetStatus::cases())
            ->assertSet('status', 'EXTRAVIADO')
            ->assertSee('Extraviado')
            ->set('status', 'Baixado')
            ->call('save')
            ->assertHasErrors('status');
    }

    public function test_deleting_open_custody_releases_its_assets(): void
    {
        $this->actingAs($this->admin);
        $custody = CustodyLog::factory()->create(['checkin_date' => null]);
        $asset = Asset::factory()->create(['status' => AssetStatus::EM_USO]);
        $custody->assets()->attach($asset->id);

        Livewire::test(Index::class)
            ->call('confirmDelete', $custody->id)
            ->call('delete');

        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
    }

    public function test_seeders_create_assets_with_enum_statuses(): void
    {
        // Os seeders de exemplo não fazem mais parte do DatabaseSeeder
        $this->seed([
            SectorSeeder::class,
            CategorySeeder::class,
            UserSeeder::class,
            AssetSeeder::class,
            CustodyLogSeeder::class,
            InventorySeeder::class,
            MaintenanceRecordSeeder::class,
        ]);

        $statuses = DB::table('assets')->distinct()->pluck('status')->all();

        $this->assertNotEmpty($statuses);
        $this->assertEmpty(array_diff($statuses, array_column(AssetStatus::cases(), 'value')));
    }

    public function test_report_filter_offers_the_enum_statuses(): void
    {
        $this->actingAs($this->admin);

        $component = Livewire::test(ReportsIndex::class);

        foreach (AssetStatus::cases() as $status) {
            $component->assertSeeHtml('<option value="'.$status->value.'">'.$status->label().'</option>');
        }
    }

    public function test_assets_pdf_shows_enum_labels_and_colors(): void
    {
        Asset::factory()->create(['status' => AssetStatus::MANUTENCAO]);

        $html = view('reports.pdf.assets', [
            'assets' => Asset::all(),
            'title' => 'Relatório Geral de Ativos',
            'filters' => ['status' => 'MANUTENCAO'],
        ])->render();

        $this->assertStringContainsString('Status: Manutenção', $html);
        $this->assertStringContainsString(
            '<span class="badge" style="'.AssetStatus::MANUTENCAO->pdfStyle().'">Manutenção</span>',
            $html
        );
    }

    public function test_asset_list_shows_enum_label_and_color(): void
    {
        $this->actingAs($this->admin);
        Asset::factory()->create(['status' => AssetStatus::EM_USO]);
        Asset::factory()->create(['status' => AssetStatus::BAIXADO]);

        Livewire::test(AssetsIndex::class)
            ->assertSee(['Em Uso', 'Baixado'])
            ->assertSeeHtml(AssetStatus::EM_USO->color())
            ->assertSeeHtml(AssetStatus::BAIXADO->color());
    }

    public function test_unused_dashboard_controller_is_gone(): void
    {
        $this->assertFileDoesNotExist(app_path('Http/Controllers/DashboardController.php'));

        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('DashboardController', $route->getActionName());
        }
    }

    public function test_dashboard_counts_assets_in_use(): void
    {
        $this->actingAs($this->admin);
        Asset::factory()->count(2)->create(['status' => AssetStatus::EM_USO]);
        Asset::factory()->create(['status' => AssetStatus::DISPONIVEL]);

        Livewire::test(Dashboard::class)->assertViewHas('assetsInUse', 2);
    }

    public function test_new_custody_lists_only_available_assets(): void
    {
        $this->actingAs($this->admin);
        foreach (AssetStatus::cases() as $status) {
            Asset::factory()->create(['status' => $status]);
        }

        Livewire::test(CustodyCreate::class)->assertViewHas(
            'assetsList',
            fn ($assets) => $assets->pluck('status')->all() === [AssetStatus::DISPONIVEL]
        );
    }

    public function test_assets_report_filters_by_status(): void
    {
        $this->actingAs($this->admin);
        $available = Asset::factory()->create(['status' => AssetStatus::DISPONIVEL]);
        Asset::factory()->create(['status' => AssetStatus::BAIXADO]);

        // O PDF é binário: a prova está nos dados entregues à view.
        $listed = null;
        View::composer('reports.pdf.assets', function ($view) use (&$listed) {
            $listed = $view->getData()['assets']->modelKeys();
        });

        $this->get(route('reports.assets', ['status' => AssetStatus::DISPONIVEL->value]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame([$available->id], $listed);
    }
}
