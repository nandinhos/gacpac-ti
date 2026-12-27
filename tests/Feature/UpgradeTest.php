<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Livewire\Maintenance\Create;
use App\Livewire\Maintenance\Index;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use App\Services\AssetConfigurationService;
use App\Services\DemoDataService;
use App\Services\MaintenanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UpgradeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->admin = $this->adminUser();
        $this->actingAs($this->admin);
    }

    private function asset(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + [
            'type' => 'COMPUTADOR',
            'status' => AssetStatus::DISPONIVEL,
            'sector_id' => Sector::factory(),
            'category_id' => Category::factory(),
        ]);
    }

    private function configure(Asset $asset, ConfigurationSource $source, array $values, string $date): void
    {
        app(AssetConfigurationService::class)->record($asset, $source, $values, $date, $this->admin);
    }

    private function screen(Asset $asset, array $values, array $fields = [])
    {
        $test = Livewire::test(Create::class, ['asset' => $asset]);

        $fields += [
            'type' => 'corretiva', 'date' => today()->toDateString(), 'description' => 'Troca de peças',
            'performed_by' => 'SGT Silva', 'is_upgrade' => true, 'values' => $values,
            'photosAfter' => [UploadedFile::fake()->image('depois.jpg')],
        ];

        foreach ($fields as $field => $value) {
            $test->set($field, $value);
        }

        return $test->call('save');
    }

    #[Test]
    public function upgrade_requires_a_component_with_a_new_value(): void
    {
        $asset = $this->asset();
        $this->configure($asset, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '8 GB'], today()->toDateString());

        $this->screen($asset, [])->assertHasErrors('values');
        $this->screen($asset, ['MEMORIA' => '   '])->assertHasErrors('values');
        $this->screen($asset, ['MEMORIA' => '8 GB'])->assertHasErrors('values.MEMORIA');

        $this->assertSame(0, MaintenanceRecord::count());
        $this->assertSame(1, AssetConfigurationChange::count());
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
    }

    #[Test]
    public function screen_shows_the_value_in_force_on_the_chosen_date_as_before(): void
    {
        $asset = $this->asset();
        $this->configure($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '4 GB'], '2025-01-10');
        $this->configure($asset, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '8 GB'], '2026-03-01');

        Livewire::test(Create::class, ['asset' => $asset])
            ->set('is_upgrade', true)
            ->assertSee('Antes: 8 GB')
            ->assertDontSeeHtml('wire:model="before')
            ->set('date', '2026-02-01')
            ->assertSee('Antes: 4 GB')
            ->assertDontSee('Antes: 8 GB')
            ->set('date', 'ontem')
            ->assertOk()
            ->assertDontSee('Antes: 4 GB');
    }

    #[Test]
    public function upgrade_writes_the_maintenance_and_the_configuration_lines(): void
    {
        $asset = $this->asset();
        $this->configure($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], '2025-01-10');

        $this->screen($asset, ['MEMORIA' => '16 GB', 'ARMAZENAMENTO' => 'SSD 480 GB'])->assertHasNoErrors();

        $record = MaintenanceRecord::sole();
        $lines = AssetConfigurationChange::where('maintenance_record_id', $record->id)->get();

        $this->assertTrue($record->is_upgrade);
        $this->assertSame(['16 GB', 'SSD 480 GB'], $lines->pluck('value')->sort()->values()->all());
        $this->assertSame([ConfigurationSource::UPGRADE], $lines->pluck('source')->unique()->all());
        $this->assertSame([$this->admin->id], $lines->pluck('user_id')->unique()->all());
        $this->assertTrue($asset->fresh()->is_modified);
        $this->assertSame(AssetStatus::MANUTENCAO, $asset->fresh()->status);
    }

    #[Test]
    public function a_failure_in_the_configuration_undoes_the_maintenance(): void
    {
        $asset = $this->asset();
        // Falha na segunda linha: a primeira e a manutenção já foram gravadas na transação.
        AssetConfigurationChange::creating(function (AssetConfigurationChange $change) {
            if ($change->value === 'SSD 480 GB') {
                throw new RuntimeException('falha simulada');
            }
        });

        $this->assertThrows(
            fn () => $this->screen($asset, ['MEMORIA' => '16 GB', 'ARMAZENAMENTO' => 'SSD 480 GB']),
            RuntimeException::class,
        );

        $this->assertSame(0, MaintenanceRecord::count());
        $this->assertSame(0, AssetConfigurationChange::count());
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
        $this->assertFalse($asset->fresh()->is_modified);
    }

    #[Test]
    public function a_failure_in_the_maintenance_leaves_no_configuration(): void
    {
        $asset = $this->asset();
        MaintenanceRecord::creating(fn () => throw new RuntimeException('falha simulada'));

        $this->assertThrows(fn () => $this->screen($asset, ['MEMORIA' => '16 GB']), RuntimeException::class);

        $this->assertSame(0, AssetConfigurationChange::count());
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
    }

    #[Test]
    #[TestWith(['MONITOR'])]
    #[TestWith(['IMPRESSORA'])]
    public function other_types_have_no_upgrade_box_and_the_server_refuses_it(string $type): void
    {
        $asset = $this->asset(['type' => $type]);

        Livewire::test(Create::class, ['asset' => $asset])
            ->assertDontSeeHtml('wire:model.live="is_upgrade"')
            ->set('is_upgrade', true)
            ->assertDontSeeHtml('id="upgrade_MEMORIA"');

        $this->screen($asset, ['MEMORIA' => '16 GB'])
            ->assertHasErrors('is_upgrade')
            ->assertSee('Só computador, notebook e servidor recebem upgrade.');

        $this->assertSame(0, MaintenanceRecord::count());
        $this->assertSame(0, AssetConfigurationChange::count());
    }

    #[Test]
    #[TestWith(['COMPUTADOR'])]
    #[TestWith(['NOTEBOOK'])]
    #[TestWith(['SERVIDOR'])]
    public function computers_have_the_upgrade_box(string $type): void
    {
        Livewire::test(Create::class, ['asset' => $this->asset(['type' => $type])])
            ->assertSeeHtml('wire:model.live="is_upgrade"');
    }

    #[Test]
    public function open_custody_refusal_explains_the_way_to_upgrade(): void
    {
        $asset = $this->asset();
        CustodyLog::factory()->create()->assets()->attach($asset);

        $this->screen($asset, ['MEMORIA' => '16 GB'])
            ->assertHasErrors('asset')
            ->assertSee('emita uma cautela nova');

        $this->assertSame(0, MaintenanceRecord::count());
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([1])]
    #[TestWith(['1'])]
    public function api_refuses_to_create_an_upgrade(mixed $value): void
    {
        $asset = $this->asset();
        Sanctum::actingAs($this->admin);

        $response = $this->postJson("/api/assets/{$asset->id}/maintenance", [
            'type' => 'corretiva', 'date' => '2026-01-10', 'description' => 'Troca de memória', 'is_upgrade' => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors('is_upgrade');

        $this->assertStringContainsString('Use a tela', $response->json('errors.is_upgrade.0'));
        $this->assertSame(0, MaintenanceRecord::count());
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
    }

    #[Test]
    #[TestWith([false, true])]
    #[TestWith([true, false])]
    public function api_refuses_to_switch_the_upgrade_flag(bool $stored, bool $sent): void
    {
        $record = MaintenanceRecord::factory()->create(['asset_id' => $this->asset()->id, 'is_upgrade' => $stored]);
        Sanctum::actingAs($this->admin);
        $url = "/api/assets/{$record->asset_id}/maintenance/{$record->id}";

        $response = $this->putJson($url, ['is_upgrade' => $sent])->assertUnprocessable()->assertJsonValidationErrors('is_upgrade');

        $this->assertStringContainsString('Use a tela', $response->json('errors.is_upgrade.0'));
        $this->assertSame($stored, $record->fresh()->is_upgrade);

        // Reenviar o mesmo valor não é troca.
        $this->putJson($url, ['is_upgrade' => $stored, 'notes' => 'ok'])->assertOk();
    }

    #[Test]
    public function the_date_of_an_upgrade_does_not_change(): void
    {
        $record = MaintenanceRecord::factory()->create(['asset_id' => $this->asset()->id, 'is_upgrade' => true, 'date' => '2026-01-10', 'next_maintenance_date' => null]);
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/assets/{$record->asset_id}/maintenance/{$record->id}", ['date' => '2026-02-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('date');

        $this->assertSame('2026-01-10', $record->fresh()->date->toDateString());
    }

    private function upgrade(Asset $asset, array $values, array $fields = []): MaintenanceRecord
    {
        $this->screen($asset, $values, $fields)->assertHasNoErrors();

        return MaintenanceRecord::latest('id')->firstOrFail();
    }

    private function memory(Asset $asset): ?string
    {
        return app(AssetConfigurationService::class)->state($asset)['MEMORIA']['current'];
    }

    #[Test]
    public function an_upgrade_is_not_deleted_by_screen_api_or_model(): void
    {
        $asset = $this->asset();
        $record = $this->upgrade($asset, ['MEMORIA' => '16 GB']);

        Livewire::test(Index::class, ['asset' => $asset])
            ->assertDontSeeHtml("confirmDelete({$record->id})")
            ->call('delete', $record->id)
            ->assertHasErrors('record')
            ->assertSee('Upgrade não é excluído.');

        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/assets/{$asset->id}/maintenance/{$record->id}")
            ->assertUnprocessable()->assertJsonValidationErrors('record');

        $this->assertThrows(fn () => $record->fresh()->delete(), LogicException::class);
        // Desmarcar antes de excluir também não passa.
        $this->assertThrows(fn () => $record->fresh()->update(['is_upgrade' => false]), LogicException::class);
        $this->assertThrows(fn () => $record->fresh()->fill(['is_upgrade' => false])->delete(), LogicException::class);

        $this->assertNotNull($record->fresh());
        $this->assertNull($record->fresh()->annulled_at);
    }

    #[Test]
    public function annulling_voids_its_lines_and_recalculates_current_and_modified(): void
    {
        $asset = $this->asset();
        $this->configure($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], '2025-01-10');
        $first = $this->upgrade($asset, ['MEMORIA' => '16 GB']);
        $second = $this->upgrade($asset, ['MEMORIA' => '32 GB']);
        $operator = $this->adminUser();
        $this->actingAs($operator);

        $screen = Livewire::test(Index::class, ['asset' => $asset])
            ->call('confirmAnnul', $second->id)
            ->set('reason', '   ')
            ->call('annul')
            ->assertHasErrors('reason');
        $this->assertNull($second->fresh()->annulled_at);

        $screen->set('reason', 'Peça devolvida')->call('annul')
            ->assertHasNoErrors()
            ->assertDispatched('configuration-changed');

        $record = $second->fresh();
        $this->assertSame([$operator->id, 'Peça devolvida'], [$record->annulled_by, $record->annulment_reason]);
        $line = AssetConfigurationChange::where('maintenance_record_id', $second->id)->sole();
        $this->assertSame([$operator->id, 'Peça devolvida'], [$line->annulled_by, $line->annulment_reason]);
        $this->assertSame('16 GB', $this->memory($asset));
        $this->assertTrue($asset->fresh()->is_modified);

        app(MaintenanceService::class)->annul($first, $operator, 'Registrado no ativo errado');

        $this->assertSame('8 GB', $this->memory($asset));
        $this->assertFalse($asset->fresh()->is_modified);
        $this->assertThrows(fn () => app(MaintenanceService::class)->annul($first->fresh(), $operator, 'De novo'), ValidationException::class);
    }

    #[Test]
    public function an_old_free_text_upgrade_can_be_annulled_and_unmarks_the_asset(): void
    {
        $asset = $this->asset(['is_modified' => true]);
        $old = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true]);

        app(MaintenanceService::class)->annul($old, $this->admin, 'Não houve troca');

        $this->assertNotNull($old->fresh()->annulled_at);
        $this->assertFalse($asset->fresh()->is_modified);
    }

    #[Test]
    public function annulling_requires_permission_to_edit_maintenance(): void
    {
        $asset = $this->asset();
        $record = $this->upgrade($asset, ['MEMORIA' => '16 GB']);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(Permission::findOrCreate('maintenance.view'));
        $this->actingAs($viewer);

        Livewire::test(Index::class, ['asset' => $asset])
            ->assertDontSeeHtml("confirmAnnul({$record->id})")
            ->call('confirmAnnul', $record->id)
            ->assertForbidden();

        $this->assertNull($record->fresh()->annulled_at);
    }

    #[Test]
    public function demo_data_is_not_cleared_while_a_demo_user_annulled_a_real_upgrade(): void
    {
        app(DemoDataService::class)->load();
        $record = MaintenanceRecord::factory()->create(['asset_id' => $this->asset()->id, 'is_upgrade' => true]);
        $demoUser = User::where('is_demo', true)->firstOrFail();

        app(MaintenanceService::class)->annul($record, $demoUser, 'Engano');

        $this->assertContains(
            "Manutenção #{$record->id} foi anulada por um usuário de exemplo (#{$demoUser->id}).",
            app(DemoDataService::class)->clear(),
        );
    }

    #[Test]
    public function history_shows_date_component_before_after_responsible_cost_and_status(): void
    {
        $asset = $this->asset();
        $this->configure($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], '2025-01-10');
        $record = $this->upgrade($asset, ['MEMORIA' => '16 GB'], ['date' => '2026-03-15', 'cost' => '320.50']);

        $history = Livewire::test(Index::class, ['asset' => $asset])->assertDontSee('registro antigo');
        $this->assertTextInOrder(['15/03/2026', 'Válido', 'Memória:', '8 GB → 16 GB', 'SGT Silva', 'R$ 320,50'], $history->html());

        app(MaintenanceService::class)->annul($record, $this->admin, 'Peça devolvida');

        $history->call('$refresh')->assertDontSee('Válido');
        $this->assertTextInOrder(['Anulado', '8 GB → 16 GB', 'Peça devolvida'], $history->html());
    }

    /** `assertSeeInOrder` do Livewire procura no JSON da resposta, onde acento e seta vêm escapados. */
    private function assertTextInOrder(array $texts, string $html): void
    {
        $rest = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)));

        foreach ($texts as $text) {
            $this->assertStringContainsString($text, $rest);
            $rest = substr($rest, strpos($rest, $text) + strlen($text));
        }
    }

    #[Test]
    public function an_old_free_text_upgrade_appears_as_an_old_record(): void
    {
        $asset = $this->asset();
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true, 'parts_replaced' => 'SSD de 240 GB']);

        Livewire::test(Index::class, ['asset' => $asset])
            ->assertSee('registro antigo')
            ->assertSee('SSD de 240 GB');
    }

    #[Test]
    public function cost_and_parts_of_an_annulled_upgrade_stay_out_of_the_totals(): void
    {
        $asset = $this->asset();
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'cost' => 100, 'next_maintenance_date' => null]);
        $record = $this->upgrade($asset, ['MEMORIA' => '16 GB'], [
            'cost' => '250', 'parts_replaced' => 'Cabo SATA', 'next_maintenance_date' => today()->addDays(10)->toDateString(),
        ]);
        $this->assertSame([$record->id], MaintenanceRecord::upcoming()->pluck('id')->all());

        app(MaintenanceService::class)->annul($record, $this->admin, 'Peça devolvida');

        $screen = Livewire::test(Index::class, ['asset' => $asset])->assertViewHas('totalCost', fn ($total) => (float) $total === 100.0);
        $this->assertTextInOrder(['Custo Total', 'R$ 100,00', 'Próxima Manutenção', 'N/A'], $screen->html());
        $this->assertTextInOrder(['R$ 250,00', 'fora do total'], $screen->html());

        $report = view('reports.pdf.maintenance', [
            'records' => MaintenanceRecord::with('asset')->get(), 'title' => 'Relatório de Manutenção', 'filters' => [],
        ])->render();
        $this->assertTextInOrder(['Custo Total:', 'R$ 100,00'], $report);
        $this->assertStringContainsString('upgrade anulado, fora do total', $report);
        $this->assertStringNotContainsString('R$ 350,00', $report);

        $this->assertSame(0, MaintenanceRecord::upcoming()->count());
    }
}
