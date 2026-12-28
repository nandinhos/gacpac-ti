<?php

namespace Tests\Feature;

use App\Livewire\Assets\Correction;
use App\Livewire\Assets\Edit;
use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\Category;
use App\Models\User;
use App\Services\AssetCorrectionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AssetCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private const JUSTIFICATION = 'Digitado errado no cadastro inicial.';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = $this->userWithRole('admin');
        $this->actingAs($this->admin);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    private function asset(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + [
            'name' => 'Computador errado', 'patrimony_number' => '1000', 'status' => 'DISPONIVEL',
            'condition' => 'BOM', 'category_id' => Category::factory(),
        ]);
    }

    private function pdf(string $name = 'nota.pdf', int $kilobytes = 10): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
    }

    private function correct(Asset $asset, array $values, ?UploadedFile $document = null): AssetCorrection
    {
        return app(AssetCorrectionService::class)->correct(
            $asset, $values, self::JUSTIFICATION, $document ?? $this->pdf(), $this->admin
        );
    }

    public function test_correction_changes_the_asset_and_records_everything(): void
    {
        $asset = $this->asset();

        Livewire::test(Correction::class, ['asset' => $asset])
            ->set('values.name', '  Computador certo ')
            ->set('values.patrimony_number', '2000')
            ->set('justification', self::JUSTIFICATION)
            ->set('document', $this->pdf('nota fiscal.pdf'))
            ->assertSee('a etiqueta precisará ser reimpressa')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('assets.edit', $asset));

        $this->assertStringContainsString('reimprima a etiqueta', session('message'));
        $this->assertSame(['Computador certo', '2000'], [$asset->fresh()->name, $asset->fresh()->patrimony_number]);

        $correction = AssetCorrection::sole();
        $this->assertSame(['old' => 'Computador errado', 'new' => 'Computador certo'], $correction->corrected_fields['name']);
        $this->assertSame(['old' => '1000', 'new' => '2000'], $correction->corrected_fields['patrimony_number']);
        $this->assertCount(2, $correction->corrected_fields);
        $this->assertSame(
            [$asset->id, $this->admin->id, self::JUSTIFICATION, 'nota fiscal.pdf', 'application/pdf', false],
            [$correction->asset_id, $correction->user_id, $correction->justification, $correction->document_name, $correction->document_mime, (bool) $correction->fresh()->is_demo]
        );
        $this->assertNotNull($correction->created_at);
        Storage::disk('local')->assertExists($correction->document_path);

        Livewire::test(Edit::class, ['asset' => $asset->fresh()])
            ->assertSee('Histórico de correções')
            ->assertSee('Computador errado → Computador certo')
            ->assertSee(route('asset-corrections.document', $correction));
    }

    public function test_correction_without_bmp_change_does_not_ask_for_a_new_label(): void
    {
        Livewire::test(Correction::class, ['asset' => $this->asset()])
            ->set('values.brand', 'Outra marca')
            ->set('justification', self::JUSTIFICATION)
            ->set('document', $this->pdf())
            ->assertDontSee('etiqueta precisará')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertStringNotContainsString('etiqueta', session('message'));
    }

    public static function refusals(): array
    {
        return [
            'sem documento' => ['document', null, self::JUSTIFICATION],
            'tipo não aceito' => ['document', ['planilha.xlsx', 10, 'application/vnd.ms-excel'], self::JUSTIFICATION],
            'acima de 10 MB' => ['document', ['grande.pdf', 10241, 'application/pdf'], self::JUSTIFICATION],
            'justificativa curta' => ['justification', ['nota.pdf', 10, 'application/pdf'], '  123456789  '],
        ];
    }

    #[DataProvider('refusals')]
    public function test_refused_correction_changes_nothing(string $errorKey, ?array $file, string $justification): void
    {
        $asset = $this->asset();

        $screen = Livewire::test(Correction::class, ['asset' => $asset])
            ->set('values.name', 'Computador certo')
            ->set('justification', $justification);

        if ($file) {
            $screen->set('document', UploadedFile::fake()->create(...$file));
        }

        $screen->call('save')->assertHasErrors($errorKey);

        $this->assertSame('Computador errado', $asset->fresh()->name);
        $this->assertSame(0, AssetCorrection::count());
        $this->assertSame([], Storage::disk('local')->allFiles('asset-corrections'));
    }

    public function test_correction_without_any_change_is_refused(): void
    {
        $asset = $this->asset();

        Livewire::test(Correction::class, ['asset' => $asset])
            ->set('justification', self::JUSTIFICATION)
            ->set('document', $this->pdf())
            ->call('save')
            ->assertHasErrors('changes');

        $this->assertSame(0, AssetCorrection::count());
        $this->assertSame([], Storage::disk('local')->allFiles('asset-corrections'));
    }

    public function test_bmp_used_by_another_asset_is_refused_and_the_file_is_removed(): void
    {
        $this->asset(['patrimony_number' => '3000']);
        $asset = $this->asset();

        Livewire::test(Correction::class, ['asset' => $asset])
            ->set('values.patrimony_number', ' 3000 ')
            ->set('justification', self::JUSTIFICATION)
            ->set('document', $this->pdf())
            ->call('save')
            ->assertHasErrors('patrimony_number')
            // O mesmo arquivo ainda serve depois de corrigir o número.
            ->set('values.patrimony_number', '3001')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('3001', $asset->fresh()->patrimony_number);
        $this->assertCount(1, Storage::disk('local')->allFiles('asset-corrections'));
    }

    public function test_failure_while_recording_rolls_back_and_removes_the_file(): void
    {
        $asset = $this->asset();
        AssetCorrection::creating(fn () => throw new RuntimeException('falha ao gravar'));

        try {
            $this->correct($asset, ['name' => 'Computador certo']);
            $this->fail('a falha foi engolida');
        } catch (RuntimeException $e) {
            $this->assertSame('falha ao gravar', $e->getMessage());
        }

        $this->assertSame('Computador errado', $asset->fresh()->name);
        $this->assertSame(0, AssetCorrection::count());
        $this->assertSame([], Storage::disk('local')->allFiles('asset-corrections'));
    }

    public function test_model_lock_stays_closed_after_a_correction(): void
    {
        $asset = $this->asset();
        $this->correct($asset, ['name' => 'Computador certo']);
        $corrected = $asset->fresh();

        $this->expectException(ValidationException::class);
        $corrected->update(['name' => 'Outro nome']);
    }

    public function test_only_correction_and_discharge_pass_through_the_model_lock(): void
    {
        $callers = collect(File::allFiles(app_path()))
            ->filter(fn ($file) => str_contains($file->getContents(), '->saveCorrection('))
            ->map(fn ($file) => $file->getRelativePathname())
            ->sort()->values()->all();

        // A descarga por cadastro indevido também exige justificativa e documento.
        $this->assertSame(['Services/AssetCorrectionService.php', 'Services/AssetDischargeService.php'], $callers);
    }

    public static function mutations(): array
    {
        return [
            'update' => [fn (AssetCorrection $c) => $c->update(['justification' => 'outra'])],
            'updateQuietly' => [fn (AssetCorrection $c) => $c->updateQuietly(['document_path' => 'outro.pdf'])],
            'save' => [fn (AssetCorrection $c) => $c->forceFill(['corrected_fields' => []])->save()],
            'delete' => [fn (AssetCorrection $c) => $c->delete()],
            'deleteQuietly' => [fn (AssetCorrection $c) => $c->deleteQuietly()],
            'destroy' => [fn (AssetCorrection $c) => AssetCorrection::destroy($c->id)],
        ];
    }

    #[DataProvider('mutations')]
    public function test_correction_cannot_be_changed_or_deleted(callable $mutate): void
    {
        $correction = AssetCorrection::factory()->create();
        $before = $correction->fresh()->getAttributes();

        try {
            $mutate($correction->fresh());
            $this->fail('a correção aceitou a mudança');
        } catch (LogicException) {
            $this->assertSame($before, $correction->fresh()->getAttributes());
        }
    }

    public function test_no_route_changes_or_deletes_a_correction(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'correction'));

        $this->assertEqualsCanonicalizing(
            ['assets.correction', 'asset-corrections.document'],
            $routes->map->getName()->values()->all()
        );
        $routes->each(fn ($route) => $this->assertSame(['GET', 'HEAD'], $route->methods()));
    }

    public function test_deleting_the_author_keeps_the_correction(): void
    {
        $correction = AssetCorrection::factory()->create();

        try {
            \DB::transaction(fn () => \DB::table('users')->where('id', $correction->user_id)->delete());
        } catch (QueryException) {
            // O banco recusa excluir quem assinou uma correção.
        }

        $this->assertNotNull($correction->fresh());
        $this->assertNotNull($correction->fresh()->author);
    }

    public function test_document_opens_only_for_who_may_correct_or_audit(): void
    {
        $correction = $this->correct($this->asset(), ['name' => 'Computador certo']);
        $url = route('asset-corrections.document', $correction);

        foreach (['admin', 'auditor'] as $role) {
            $this->actingAs($this->userWithRole($role))->get($url)->assertOk()
                ->assertHeader('content-disposition', 'inline; filename=nota.pdf');
        }

        foreach (['operator', 'viewer'] as $role) {
            $this->actingAs($this->userWithRole($role))->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_only_who_may_correct_opens_the_screen_and_sees_the_document_link(): void
    {
        $asset = $this->asset();
        $correction = $this->correct($asset, ['name' => 'Computador certo']);

        $this->actingAs($this->userWithRole('operator'));
        $this->get(route('assets.correction', $asset))->assertForbidden();
        Livewire::test(Correction::class, ['asset' => $asset])->assertForbidden();
        Livewire::test(Edit::class, ['asset' => $asset->fresh()])
            ->assertSee('Histórico de correções')
            ->assertDontSee(route('asset-corrections.document', $correction))
            ->assertDontSee(route('assets.correction', $asset));
    }

    public function test_api_refusal_points_to_the_screen(): void
    {
        Sanctum::actingAs($this->admin);
        $asset = $this->asset();

        $this->putJson("/api/assets/{$asset->id}", ['name' => 'Outro nome'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', fn (string $message) => str_contains($message, 'na tela "Corrigir dado oficial"'));
    }
}
