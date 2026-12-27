<?php

namespace Tests\Feature;

use App\Livewire\Assets\Create;
use App\Livewire\Assets\Edit;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OfficialDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = $this->adminUser();
        $this->actingAs($admin);
        Sanctum::actingAs($admin);
    }

    public static function officialFields(): array
    {
        return collect(Asset::OFFICIAL_FIELDS)->mapWithKeys(fn (string $field) => [$field => [$field]])->all();
    }

    private function asset(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + [
            'status' => 'DISPONIVEL', 'condition' => 'BOM', 'category_id' => Category::factory(),
        ]);
    }

    private function newBody(array $attributes = []): array
    {
        return $attributes + [
            'qr_code' => 'QR-NOVO', 'name' => 'Ativo novo', 'status' => 'DISPONIVEL',
            'category_id' => Category::factory()->create()->id, 'sector_id' => Sector::factory()->create()->id,
        ];
    }

    #[DataProvider('officialFields')]
    public function test_direct_update_refuses_to_change_a_filled_field(string $field): void
    {
        $asset = $this->asset();
        $original = $asset->{$field};

        foreach (['update', 'updateQuietly'] as $method) {
            foreach (['Outro valor', ''] as $value) {
                try {
                    $asset->fresh()->{$method}([$field => $value]);
                    $this->fail("{$method} mudou {$field}");
                } catch (ValidationException $e) {
                    $this->assertSame([$field], array_keys($e->errors()));
                }
            }
        }

        $this->assertSame($original, $asset->fresh()->{$field});
        $this->assertTrue($asset->fresh()->update([$field => $original, 'location' => 'Sala 1']));
        $this->assertSame('Sala 1', $asset->fresh()->location);
    }

    #[DataProvider('officialFields')]
    public function test_edit_screen_refuses_to_change_a_filled_field(string $field): void
    {
        $asset = $this->asset();

        Livewire::test(Edit::class, ['asset' => $asset])
            ->set($field, 'Outro valor')
            ->call('save')
            ->assertHasErrors($field);

        $this->assertSame($asset->{$field}, $asset->fresh()->{$field});
    }

    #[DataProvider('officialFields')]
    public function test_api_refuses_to_change_a_filled_field(string $field): void
    {
        $asset = $this->asset();

        $this->putJson("/api/assets/{$asset->id}", [$field => 'Outro valor'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
        $this->assertSame($asset->{$field}, $asset->fresh()->{$field});

        $this->putJson("/api/assets/{$asset->id}", [$field => $asset->{$field}])->assertOk();
        $this->assertSame($asset->{$field}, $asset->fresh()->{$field});
    }

    public function test_an_empty_field_is_filled_only_once(): void
    {
        $asset = $this->asset(['brand' => null, 'model' => '', 'serial_number' => null, 'patrimony_number' => null]);

        Livewire::test(Edit::class, ['asset' => $asset])->set('location', 'Sala 2')->call('save')->assertHasNoErrors();
        $this->assertNull($asset->fresh()->patrimony_number);

        Livewire::test(Edit::class, ['asset' => $asset->fresh()])
            ->set('brand', 'Dell')->set('model', 'Vostro')->set('serial_number', 'SN-1')->set('patrimony_number', ' 12345 ')
            ->call('save')->assertHasNoErrors();

        $asset->refresh();
        $this->assertSame(['Dell', 'Vostro', 'SN-1', '12345'], [$asset->brand, $asset->model, $asset->serial_number, $asset->patrimony_number]);

        $this->putJson("/api/assets/{$asset->id}", ['patrimony_number' => '99999'])->assertUnprocessable();
        $this->putJson("/api/assets/{$asset->id}", ['patrimony_number' => ' 12345 '])->assertOk();
        $this->assertSame('12345', $asset->fresh()->patrimony_number);
    }

    public function test_screen_shows_official_data_read_only_only_when_filled(): void
    {
        $asset = $this->asset(['brand' => 'Dell', 'patrimony_number' => null]);

        $html = Livewire::test(Edit::class, ['asset' => $asset])->assertSee('Dados do sistema oficial')->html();

        foreach (['name' => true, 'qr_code' => true, 'brand' => true, 'patrimony_number' => false] as $field => $readOnly) {
            preg_match('/<input[^>]*id="'.$field.'"[^>]*>/', $html, $input);
            $this->assertSame($readOnly, str_contains($input[0], 'readonly'), $field);
        }
    }

    public function test_patrimony_number_is_stored_trimmed_and_empty_becomes_null(): void
    {
        $this->assertSame('777', $this->asset(['patrimony_number' => "  777\t"])->fresh()->patrimony_number);
        $this->assertNull($this->asset(['patrimony_number' => '   '])->fresh()->patrimony_number);
        $this->assertNull($this->asset(['patrimony_number' => ''])->fresh()->patrimony_number);
    }

    public function test_repeated_patrimony_is_a_validation_error_on_the_screens(): void
    {
        $this->asset(['patrimony_number' => '500']);

        Livewire::test(Create::class)
            ->set('name', 'Repetido')
            ->set('category_id', Category::factory()->create()->id)
            ->set('patrimony_number', ' 500 ')
            ->call('save')
            ->assertHasErrors('patrimony_number')
            ->assertSee('Este BMP (patrimônio) já está cadastrado em outro ativo.');

        $blank = $this->asset(['patrimony_number' => null]);
        Livewire::test(Edit::class, ['asset' => $blank])
            ->set('patrimony_number', '500')
            ->call('save')
            ->assertHasErrors('patrimony_number');

        $this->assertNull($blank->fresh()->patrimony_number);
        $this->assertSame(1, Asset::where('patrimony_number', '500')->count());
    }

    public function test_api_accepts_shows_and_refuses_repeated_patrimony(): void
    {
        $this->postJson('/api/assets', $this->newBody(['patrimony_number' => ' 600 ']))
            ->assertCreated()
            ->assertJsonPath('data.patrimony_number', '600');

        $this->postJson('/api/assets', $this->newBody(['qr_code' => 'QR-OUTRO', 'patrimony_number' => '600']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patrimony_number');

        $blank = $this->asset(['patrimony_number' => null]);
        $this->putJson("/api/assets/{$blank->id}", ['patrimony_number' => '600'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patrimony_number');
    }

    public function test_deleted_asset_frees_its_patrimony_and_cannot_take_it_back(): void
    {
        $old = $this->asset(['patrimony_number' => '700']);
        $old->delete();
        $this->asset(['patrimony_number' => '700']);

        $this->expectException(ValidationException::class);
        $old->restore();
    }

    public function test_concurrent_registration_is_a_validation_error(): void
    {
        $other = $this->asset(['patrimony_number' => null]);
        // O outro cadastro grava o número depois da consulta e antes deste.
        Asset::creating(fn () => DB::table('assets')->where('id', $other->id)->update(['patrimony_number' => '800']));

        $this->expectException(ValidationException::class);
        DB::transaction(fn () => $this->asset(['patrimony_number' => '800']));
    }

    public function test_no_screen_or_pdf_says_only_patrimony_number(): void
    {
        foreach ([...File::allFiles(resource_path('views')), ...File::allFiles(lang_path())] as $file) {
            // "Patrimônio" sozinho como rótulo, coluna ou abreviação.
            $this->assertDoesNotMatchRegularExpression(
                '/número de patrimônio|[>\'"]Patrimônio[<\'"]|\bPat:/iu', $file->getContents(), $file->getRelativePathname()
            );
        }

        Livewire::test(Create::class)->assertSee('BMP (patrimônio)')
            ->set('patrimony_number', str_repeat('9', 256))->call('save')
            ->assertSee('campo BMP (patrimônio)');
    }

    public function test_app_code_does_not_write_assets_around_the_model(): void
    {
        $writes = '/(DB::table\(\s*[\'"]assets[\'"]\)|Asset::[^;]*|assets\(\))[^;]*->\s*(update|upsert|insert\w*|updateOrInsert|increment|decrement)\s*\(/';

        foreach (File::allFiles(app_path()) as $file) {
            $this->assertDoesNotMatchRegularExpression($writes, $file->getContents(), $file->getRelativePathname());
        }

        // A expressão acusa as duas formas proibidas.
        $this->assertMatchesRegularExpression($writes, "DB::table('assets')->where('id', 1)->update(['name' => 'x']);");
        $this->assertMatchesRegularExpression($writes, "Asset::query()->whereKey(1)->update(['name' => 'x']);");
    }
}
