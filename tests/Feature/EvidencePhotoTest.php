<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Enums\PhotoMoment;
use App\Livewire\Assets\Configuration;
use App\Livewire\Assets\Edit;
use App\Livewire\Maintenance\Create;
use App\Livewire\Maintenance\Index;
use App\Livewire\Photos\Index as PhotosIndex;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\AssetPhoto;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use App\Services\AssetPhotoService;
use App\Services\DemoDataService;
use App\Services\MaintenanceService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class EvidencePhotoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutDefer();
        $this->admin = $this->adminUser();
        $this->actingAs($this->admin);
    }

    private function asset(): Asset
    {
        return Asset::factory()->create([
            'type' => 'COMPUTADOR',
            'status' => AssetStatus::DISPONIVEL,
            'sector_id' => Sector::factory(),
            'category_id' => Category::factory(),
        ]);
    }

    private function image(string $name = 'foto.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name);
    }

    private function screen(Asset $asset, array $before = [], array $after = [])
    {
        return Livewire::test(Create::class, ['asset' => $asset])
            ->set('description', 'Troca de memória')
            ->set('performed_by', 'SGT Silva')
            ->set('is_upgrade', true)
            ->set('values', ['MEMORIA' => '16 GB'])
            ->set('photosBefore', $before)
            ->set('photosAfter', $after)
            ->call('save');
    }

    private function upgrade(Asset $asset, int $before = 1, int $after = 1): MaintenanceRecord
    {
        $this->screen(
            $asset,
            array_map(fn () => $this->image(), range(1, $before)),
            array_map(fn () => $this->image(), range(1, $after)),
        )->assertHasNoErrors();

        return MaintenanceRecord::latest('id')->firstOrFail();
    }

    private function assertNothingWritten(Asset $asset): void
    {
        $this->assertSame(0, MaintenanceRecord::count());
        $this->assertSame(0, AssetConfigurationChange::count());
        $this->assertSame(0, AssetPhoto::count());
        $this->assertSame([], Storage::disk('local')->allFiles('asset-photos'));
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
    }

    #[Test]
    public function an_upgrade_without_an_after_photo_writes_nothing(): void
    {
        $asset = $this->asset();

        $this->screen($asset, [$this->image()])
            ->assertHasErrors('photosAfter')
            ->assertSee('Envie ao menos uma foto de depois do upgrade.');

        $this->assertNothingWritten($asset);
    }

    #[Test]
    public function upgrade_photos_keep_moment_origin_author_and_server_date(): void
    {
        $this->freezeSecond();
        $record = $this->upgrade($this->asset(), before: 1, after: 2);

        $photos = $record->photos()->orderBy('id')->get();

        $this->assertSame(
            [PhotoMoment::ANTES, PhotoMoment::DEPOIS, PhotoMoment::DEPOIS],
            $photos->pluck('moment')->all(),
        );
        $this->assertSame([$this->admin->id], $photos->pluck('user_id')->unique()->all());
        $this->assertTrue($photos->every(fn (AssetPhoto $photo) => $photo->uploaded_at->equalTo(now())));
        $photos->each(fn (AssetPhoto $photo) => Storage::disk('local')->assertExists($photo->url));
    }

    #[Test]
    public function the_before_photo_is_optional_and_an_invalid_file_is_refused(): void
    {
        $asset = $this->asset();

        $this->screen($asset, [], [UploadedFile::fake()->create('laudo.pdf', 10, 'application/pdf')])
            ->assertHasErrors('photosAfter.0');
        $this->screen($asset, [], [$this->image()->size(AssetPhotoService::MAX_KB + 1)])
            ->assertHasErrors('photosAfter.0');
        $this->assertNothingWritten($asset);

        $this->screen($asset, [], [$this->image()])->assertHasNoErrors();
        $this->assertSame(1, AssetPhoto::count());
    }

    #[Test]
    public function a_failure_while_saving_the_upgrade_leaves_no_file_on_disk(): void
    {
        $asset = $this->asset();
        // A terceira foto falha: a manutenção, a configuração e dois arquivos já foram gravados.
        $created = 0;
        AssetPhoto::creating(function () use (&$created) {
            if (++$created === 3) {
                throw new RuntimeException('falha simulada');
            }
        });

        $this->assertThrows(
            fn () => $this->screen($asset, [$this->image()], [$this->image(), $this->image()]),
            RuntimeException::class,
        );

        $this->assertNothingWritten($asset);
    }

    private function survey(Asset $asset, array $photos, string $source = 'LEVANTAMENTO')
    {
        return Livewire::test(Configuration::class, ['asset' => $asset])
            ->set('source', $source)
            ->set('values', ['MEMORIA' => '8 GB', 'PROCESSADOR' => 'Core i5'])
            ->set('photos', $photos)
            ->call('save');
    }

    #[Test]
    public function a_survey_takes_found_photos_without_requiring_them(): void
    {
        $asset = $this->asset();

        $this->survey($asset, [])->assertHasNoErrors();
        $this->assertSame(0, AssetPhoto::count());

        $this->survey($asset, [$this->image(), $this->image()])->assertHasNoErrors();

        $photos = AssetPhoto::get();
        $this->assertCount(2, $photos);
        $this->assertSame([PhotoMoment::ENCONTRADO], $photos->pluck('moment')->unique()->all());
        $this->assertSame([$this->admin->id], $photos->pluck('user_id')->unique()->all());
        $this->assertSame(ConfigurationSource::LEVANTAMENTO, AssetConfigurationChange::findOrFail($photos[0]->asset_configuration_change_id)->source);

        // Mesma proteção das fotos de upgrade.
        $this->assertThrows(fn () => $photos[0]->delete(), LogicException::class);
        Livewire::test(Edit::class, ['asset' => $asset])->call('deletePhoto', $photos[0]->id)->assertHasErrors('photo')->assertDispatched('close-confirm-delete-photo');
        $this->assertNotNull($photos[0]->fresh());

        // De fábrica não leva foto do que foi encontrado.
        $this->survey($asset, [$this->image()], 'FABRICA')->assertHasNoErrors();
        $this->assertSame(2, AssetPhoto::count());
    }

    #[Test]
    public function a_failure_in_a_survey_leaves_no_file_on_disk(): void
    {
        $asset = $this->asset();
        $created = 0;
        AssetPhoto::creating(function () use (&$created) {
            if (++$created === 2) {
                throw new RuntimeException('falha simulada');
            }
        });

        $this->assertThrows(fn () => $this->survey($asset, [$this->image(), $this->image()]), RuntimeException::class);

        $this->assertSame(0, AssetConfigurationChange::count());
        $this->assertSame(0, AssetPhoto::count());
        $this->assertSame([], Storage::disk('local')->allFiles('asset-photos'));
    }

    #[Test]
    public function evidence_is_not_deleted_or_replaced_by_any_path(): void
    {
        $asset = $this->asset();
        $photo = $this->upgrade($asset)->photos()->firstOrFail();

        foreach ([Edit::class, PhotosIndex::class] as $component) {
            Livewire::test($component, ['asset' => $asset])
                ->call('deletePhoto', $photo->id)
                ->assertHasErrors('photo')
                ->assertDontSeeHtml("id: {$photo->id} }")
                ->assertDontSeeHtml("deletePhotoId = {$photo->id};");
        }

        $this->assertThrows(fn () => $photo->fresh()->delete(), LogicException::class);
        $this->assertThrows(fn () => AssetPhoto::destroy($photo->id), LogicException::class);
        $this->assertThrows(fn () => $photo->fresh()->update(['url' => 'asset-photos/outra.jpg']), LogicException::class);
        // Tirar o momento para depois excluir também não passa.
        $this->assertThrows(fn () => $photo->fresh()->update(['moment' => null]), LogicException::class);
        $this->assertThrows(fn () => $photo->fresh()->fill(['moment' => null])->delete(), LogicException::class);
        $this->assertThrows(fn () => DB::transaction(fn () => $asset->fresh()->forceDelete()), QueryException::class);

        $this->assertNotNull($photo->fresh());
        Storage::disk('local')->assertExists($photo->url);
    }

    #[Test]
    public function a_common_photo_is_still_deleted(): void
    {
        $asset = $this->asset();
        Livewire::test(Edit::class, ['asset' => $asset])->set('uploadPhotos', [$this->image()])->call('savePhotos');
        $photo = AssetPhoto::sole();

        Livewire::test(Edit::class, ['asset' => $asset])->call('deletePhoto', $photo->id)->assertHasNoErrors();

        $this->assertSoftDeleted($photo);
        Storage::disk('local')->assertExists($photo->url);
    }

    #[Test]
    public function annulling_requires_a_reason_and_keeps_the_photo_marked(): void
    {
        $asset = $this->asset();
        $before = $this->upgrade($asset)->photos()->where('moment', PhotoMoment::ANTES)->sole();

        $screen = Livewire::test(Edit::class, ['asset' => $asset])
            ->set('activeTab', 'fotos')
            ->call('confirmAnnulPhoto', $before->id)
            ->set('annulmentReason', '  ')
            ->call('annulPhoto')
            ->assertHasErrors('annulmentReason');
        $this->assertNull($before->fresh()->annulled_at);

        $screen->set('annulmentReason', 'Foto de outra máquina')
            ->call('annulPhoto')
            ->assertHasNoErrors()
            ->assertSee('Anulada')
            ->assertSee('Foto de outra máquina');

        $photo = $before->fresh();
        $this->assertSame([$this->admin->id, 'Foto de outra máquina'], [$photo->annulled_by, $photo->annulment_reason]);
        $this->assertFalse($photo->is_primary);
        $this->assertSame(1, AssetPhoto::where('is_primary', true)->count());
        Storage::disk('local')->assertExists($photo->url);
        $this->get($photo->storage_url)->assertOk();
        // A anulação não se desfaz.
        $this->assertThrows(fn () => $photo->forceFill(['annulled_at' => null])->save(), LogicException::class);
        $this->assertThrows(fn () => $photo->annul($this->admin, 'De novo'), LogicException::class);
    }

    #[Test]
    public function annulling_the_last_after_photo_asks_for_another_in_the_same_step(): void
    {
        $asset = $this->asset();
        $record = $this->upgrade($asset);
        $after = $record->photos()->where('moment', PhotoMoment::DEPOIS)->sole();

        $screen = Livewire::test(Edit::class, ['asset' => $asset])
            ->call('confirmAnnulPhoto', $after->id)
            ->assertSee('Nova foto de depois')
            ->set('annulmentReason', 'Desfocada')
            ->call('annulPhoto')
            ->assertHasErrors('replacement');
        $this->assertNull($after->fresh()->annulled_at);

        $screen->set('replacement', $this->image('nova.jpg'))->call('annulPhoto')->assertHasNoErrors();

        $this->assertNotNull($after->fresh()->annulled_at);
        $new = $record->photos()->where('moment', PhotoMoment::DEPOIS)->whereNull('annulled_at')->sole();
        $this->assertSame($this->admin->id, $new->user_id);
        Storage::disk('local')->assertExists($new->url);
    }

    #[Test]
    public function another_valid_after_photo_or_an_annulled_upgrade_needs_no_replacement(): void
    {
        $asset = $this->asset();
        $record = $this->upgrade($asset, after: 2);
        [$first, $second] = $record->photos()->where('moment', PhotoMoment::DEPOIS)->orderBy('id')->get();
        $photos = app(AssetPhotoService::class);

        $photos->annul($first, $this->admin, 'Repetida');
        $this->assertTrue($photos->needsReplacement($second));

        app(MaintenanceService::class)->annul($record, $this->admin, 'Engano');
        $photos->annul($second, $this->admin, 'Upgrade anulado');

        $this->assertNotNull($second->fresh()->annulled_at);
    }

    #[Test]
    public function history_shows_before_and_after_with_date_and_author(): void
    {
        $asset = $this->asset();
        $record = $this->upgrade($asset);

        $html = Livewire::test(Index::class, ['asset' => $asset])
            ->assertSeeHtml('data-momento="ANTES"')
            ->assertSeeHtml('data-momento="DEPOIS"')
            ->assertSeeHtml('open-lightbox')
            ->assertSee($this->admin->name)
            ->html();

        foreach ($record->photos as $photo) {
            $this->assertStringContainsString($photo->storage_url, $html);
            $this->assertStringContainsString($photo->uploaded_at->format('d/m/Y H:i'), $html);
        }
    }

    #[Test]
    public function demo_evidence_leaves_with_the_demo_asset(): void
    {
        app(DemoDataService::class)->load();
        $desktop = Asset::where('qr_code', 'EXEMPLO-0001')->sole();
        $this->survey($desktop, [$this->image()])->assertHasNoErrors();
        $path = $desktop->photos()->whereNotNull('moment')->sole()->url;

        $this->assertSame([], app(DemoDataService::class)->clear());

        $this->assertSame(0, AssetPhoto::count());
        Storage::disk('local')->assertMissing($path);
    }

    #[Test]
    public function demo_data_is_not_cleared_while_a_demo_user_annulled_a_real_photo(): void
    {
        app(DemoDataService::class)->load();
        $photo = $this->upgrade($this->asset())->photos()->where('moment', PhotoMoment::ANTES)->sole();
        app(AssetPhotoService::class)->annul($photo, User::where('is_demo', true)->firstOrFail(), 'Engano');

        $this->assertContains("Foto #{$photo->id} foi enviada ou anulada por um usuário de exemplo.", app(DemoDataService::class)->clear());
    }
}
