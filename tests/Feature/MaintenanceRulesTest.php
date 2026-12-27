<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Assets\Edit;
use App\Livewire\Maintenance\Create;
use App\Livewire\Maintenance\Index;
use App\Models\Asset;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MaintenanceRulesTest extends TestCase
{
    use RefreshDatabase;

    private function asset(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + [
            'status' => AssetStatus::DISPONIVEL,
            'sector_id' => Sector::factory(),
            'category_id' => Category::factory(),
        ]);
    }

    private function body(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'corretiva',
            'date' => '2026-02-06',
            'description' => 'Troca de fonte',
            'performed_by' => 'SGT Silva',
        ];
    }

    private function screen(Asset $asset, array $body)
    {
        $test = Livewire::actingAs($this->adminUser())->test(Create::class, ['asset' => $asset]);

        foreach ($body as $field => $value) {
            $test->set($field, $value);
        }

        return $test->call('save');
    }

    private function api(Asset $asset, array $body)
    {
        Sanctum::actingAs($this->adminUser());

        return $this->postJson("/api/assets/{$asset->id}/maintenance", $body);
    }

    #[Test]
    public function screen_and_api_leave_the_asset_in_the_same_state(): void
    {
        $destination = Sector::factory()->create();
        // Sem upgrade: desde a fase 7 ele só se registra pela tela (ver UpgradeTest).
        $body = $this->body(['sector_id' => $destination->id]);
        [$onScreen, $onApi] = [$this->asset(), $this->asset()];

        $this->screen($onScreen, $body)->assertHasNoErrors();
        $this->api($onApi, $body)->assertCreated();

        foreach ([$onScreen->fresh(), $onApi->fresh()] as $asset) {
            $this->assertSame(AssetStatus::MANUTENCAO, $asset->status);
            $this->assertSame($destination->id, $asset->sector_id);
            $this->assertFalse($asset->is_modified);
        }
    }

    #[Test]
    public function only_the_two_types_are_accepted_on_screen_and_api(): void
    {
        $asset = $this->asset();

        $this->screen($asset, $this->body(['type' => 'preditiva']))->assertHasErrors('type');
        $this->api($asset, $this->body(['type' => 'preditiva']))->assertUnprocessable()->assertJsonValidationErrors('type');

        $record = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'type' => 'corretiva']);
        $url = "/api/assets/{$asset->id}/maintenance/{$record->id}";

        $this->putJson($url, ['type' => 'preditiva'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->putJson($url, ['type' => 'preventiva'])->assertOk();

        $this->assertSame('preventiva', $record->fresh()->type);
        $this->assertSame(1, MaintenanceRecord::count());
    }

    #[Test]
    #[TestWith([AssetStatus::BAIXADO])]
    #[TestWith([AssetStatus::EXTRAVIADO])]
    public function written_off_or_missing_asset_is_refused_on_screen_and_api(AssetStatus $status): void
    {
        $asset = $this->asset(['status' => $status]);
        $message = "Este ativo está com o status {$status->label()} e não recebe manutenção.";

        $this->screen($asset, $this->body())->assertHasErrors('asset')->assertSee($message);
        $this->api($asset, $this->body())->assertUnprocessable()->assertJsonPath('errors.asset.0', $message);

        $this->assertSame(0, MaintenanceRecord::count());
        $this->assertSame($status, $asset->fresh()->status);
    }

    #[Test]
    public function api_validates_dates_cost_and_text_sizes_like_the_screen(): void
    {
        $asset = $this->asset();
        $invalid = [
            'next_maintenance_date' => '2026-02-06',
            'cost' => -1,
            'description' => str_repeat('a', 1001),
            'performed_by' => str_repeat('a', 256),
            'notes' => str_repeat('a', 2001),
            'parts_replaced' => str_repeat('a', 2001),
        ];
        $fields = array_keys($invalid);

        $this->screen($asset, $this->body($invalid))->assertHasErrors($fields);
        $this->api($asset, $this->body($invalid))->assertUnprocessable()->assertJsonValidationErrors($fields);
        $this->assertSame(0, MaintenanceRecord::count());

        $record = MaintenanceRecord::factory()->create([
            'asset_id' => $asset->id,
            'date' => '2026-02-06',
            'next_maintenance_date' => '2026-03-06',
        ]);
        $url = "/api/assets/{$asset->id}/maintenance/{$record->id}";

        $this->putJson($url, $invalid)->assertUnprocessable()->assertJsonValidationErrors(array_diff($fields, ['next_maintenance_date']));

        // Cada data sozinha é comparada com a que já está gravada.
        $this->putJson($url, ['next_maintenance_date' => '2026-02-01'])->assertUnprocessable()->assertJsonValidationErrors('next_maintenance_date');
        $this->putJson($url, ['date' => '2026-04-01'])->assertUnprocessable()->assertJsonValidationErrors('next_maintenance_date');
        $this->putJson($url, ['next_maintenance_date' => '2026-05-01'])->assertOk();

        $this->assertSame('2026-02-06', $record->fresh()->date->toDateString());
    }

    #[Test]
    public function cost_typed_on_screen_appears_in_the_history_and_in_the_report(): void
    {
        $asset = $this->asset();
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'cost' => 100]);

        Livewire::actingAs($this->adminUser())->test(Create::class, ['asset' => $asset])
            ->assertSeeHtml('wire:model="cost"');
        $this->screen($asset, $this->body(['cost' => '1234.56']))->assertHasNoErrors();

        Livewire::test(Index::class, ['asset' => $asset])
            ->assertSee('R$ 1.234,56')
            ->assertSee('R$ 1.334,56');

        $records = MaintenanceRecord::with('asset')->get();
        $report = view('reports.pdf.maintenance', ['records' => $records, 'title' => 'Relatório de Manutenção', 'filters' => []])->render();

        $this->assertStringContainsString('R$ 1.234,56', $report);
        $this->assertStringContainsString('R$ 1.334,56', $report);
    }

    #[Test]
    public function empty_cost_and_next_date_are_accepted_on_screen(): void
    {
        $asset = $this->asset();

        // Campo apagado no navegador chega como texto vazio.
        $this->screen($asset, $this->body(['cost' => '', 'next_maintenance_date' => '']))->assertHasNoErrors();

        $record = MaintenanceRecord::sole();
        $this->assertSame('0.00', $record->cost);
        $this->assertNull($record->next_maintenance_date);
    }

    #[Test]
    public function concluding_returns_the_asset_to_available(): void
    {
        $asset = $this->asset(['status' => AssetStatus::MANUTENCAO]);

        Livewire::actingAs($this->adminUser())->test(Index::class, ['asset' => $asset])
            ->assertSee('Concluir manutenção')
            ->call('conclude')
            ->assertHasNoErrors()
            ->assertDispatched('maintenance-concluded')
            ->assertDontSee('Concluir manutenção');

        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
    }

    #[Test]
    public function only_an_asset_in_maintenance_can_be_concluded(): void
    {
        $asset = $this->asset(['status' => AssetStatus::BAIXADO]);

        Livewire::actingAs($this->adminUser())->test(Index::class, ['asset' => $asset])
            ->assertDontSee('Concluir manutenção')
            ->call('conclude')
            ->assertHasErrors('asset');

        $this->assertSame(AssetStatus::BAIXADO, $asset->fresh()->status);
    }

    #[Test]
    public function concluding_requires_permission_to_edit_maintenance(): void
    {
        $asset = $this->asset(['status' => AssetStatus::MANUTENCAO]);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(Permission::findOrCreate('maintenance.view'));

        Livewire::actingAs($viewer)->test(Index::class, ['asset' => $asset])
            ->assertDontSee('Concluir manutenção')
            ->call('conclude')
            ->assertForbidden();

        $this->assertSame(AssetStatus::MANUTENCAO, $asset->fresh()->status);
    }

    #[Test]
    public function open_edit_form_follows_the_conclusion(): void
    {
        $asset = $this->asset(['status' => AssetStatus::MANUTENCAO]);
        $form = Livewire::actingAs($this->adminUser())->test(Edit::class, ['asset' => $asset]);

        Livewire::test(Index::class, ['asset' => $asset])->call('conclude');

        $form->dispatch('maintenance-concluded')->assertSet('status', AssetStatus::DISPONIVEL->value);
    }
}
