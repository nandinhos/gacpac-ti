<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Enums\DischargeReason;
use App\Enums\SealStatus;
use App\Livewire\Assets;
use App\Livewire\Dashboard;
use App\Livewire\Inventory\Show as InventoryShow;
use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\AssetDischarge;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CustodyDocument;
use App\Models\CustodyReturn;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use App\Services\AssetConfigurationService;
use App\Services\AssetDischargeService;
use App\Services\CustodyService;
use App\Services\InventoryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * O ativo só sai da carga pela descarga: motivo, justificativa e documento.
 */
class AssetDischargeTest extends TestCase
{
    use RefreshDatabase;

    private const JUSTIFICATION = 'Placa-mãe queimada, sem peça de reposição.';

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
            'condition' => 'BOM',
            'category_id' => Category::factory(),
        ]);
    }

    private function modified(): Asset
    {
        $asset = $this->asset();
        $service = app(AssetConfigurationService::class);
        $service->record($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], now()->subYear()->toDateString(), $this->admin);
        MaintenanceRecord::factory()->create([
            'asset_id' => $asset->id, 'is_upgrade' => true, 'date' => now(),
            'description' => 'Troca de memória', 'parts_replaced' => 'Fonte 500W',
        ]);
        $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '16 GB'], now()->toDateString(), $this->admin);

        return $asset->fresh();
    }

    private function document(string $name = 'laudo.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    private function discharge(Asset $asset, array $with = []): AssetDischarge
    {
        return app(AssetDischargeService::class)->discharge(
            $asset,
            $with['reason'] ?? DischargeReason::AVARIADO->value,
            $with['justification'] ?? self::JUSTIFICATION,
            array_key_exists('document', $with) ? $with['document'] : $this->document(),
            $with['parts'] ?? false,
            $this->admin,
        );
    }

    private function assertStillInCharge(Asset $asset): void
    {
        $this->assertNotSame(AssetStatus::BAIXADO, $asset->fresh()->status);
        $this->assertSame(0, AssetDischarge::count());
        $this->assertSame([], Storage::disk('local')->allFiles('asset-discharges'));
    }

    public function test_screen_discharges_with_reason_justification_and_document(): void
    {
        $asset = $this->asset();

        Livewire::test(Assets\Discharge::class, ['asset' => $asset])
            ->set('reason', 'AVARIADO')
            ->set('justification', self::JUSTIFICATION)
            ->set('document', $this->document())
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('assets.edit', $asset));

        $discharge = AssetDischarge::sole();
        $this->assertSame(AssetStatus::BAIXADO, $asset->fresh()->status);
        $this->assertNotSoftDeleted($asset);
        $this->assertSame([$asset->id, $this->admin->id, DischargeReason::AVARIADO, self::JUSTIFICATION, 'laudo.pdf'],
            [$discharge->asset_id, $discharge->user_id, $discharge->reason, $discharge->justification, $discharge->document_name]);
        $this->assertSame(CustodyDocument::fingerprint($discharge->document_path), $discharge->sha256);
        Storage::disk('local')->assertExists($discharge->document_path);

        foreach ([[AssetDischarge::class, $discharge->id, 'created'], [Asset::class, $asset->id, 'updated']] as [$type, $id, $event]) {
            $this->assertTrue(AuditLog::where(['auditable_type' => $type, 'auditable_id' => $id, 'event' => $event, 'user_id' => $this->admin->id])->exists());
        }

        $this->get(route('assets.edit', $asset))->assertOk()
            ->assertSee(['Ativo descarregado', 'Avariado, sem conserto', self::JUSTIFICATION, 'laudo.pdf', $discharge->sha256])
            ->assertDontSee(route('assets.discharge', $asset));
        $this->get(route('asset-discharges.document', $discharge))->assertOk();
    }

    public static function incomplete(): array
    {
        return [
            'sem motivo' => [['reason' => ''], 'reason'],
            'motivo inventado' => [['reason' => 'PERDIDO'], 'reason'],
            'sem justificativa' => [['justification' => '   '], 'justification'],
            'justificativa curta' => [['justification' => 'quebrou'], 'justification'],
            'sem documento' => [['document' => null], 'document'],
            'arquivo não aceito' => [['document' => UploadedFile::fake()->create('laudo.exe', 5, 'application/x-msdownload')], 'document'],
            'arquivo grande' => [['document' => UploadedFile::fake()->create('laudo.pdf', 10241, 'application/pdf')], 'document'],
        ];
    }

    #[DataProvider('incomplete')]
    public function test_nothing_is_discharged_without_the_proof(array $with, string $field): void
    {
        $asset = $this->asset();

        try {
            $this->discharge($asset, $with);
            $this->fail('descarregou sem a prova');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }

        $this->assertStillInCharge($asset);
    }

    public function test_asset_in_open_custody_is_refused_and_the_screen_leads_to_it(): void
    {
        $asset = $this->asset();
        $custody = app(CustodyService::class)->create(['user_id' => $this->admin->id, 'checkout_date' => now()->toDateString()], [$asset->id]);

        Livewire::test(Assets\Discharge::class, ['asset' => $asset])
            ->assertSee('Este ativo está em uma cautela aberta')
            ->assertSee(route('custody.show', $custody))
            ->assertDontSee('Registrar descarga');

        try {
            $this->discharge($asset);
            $this->fail('descarregou ativo em cautela');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('asset', $e->errors());
        }

        $this->assertStillInCharge($asset);
    }

    public function test_modified_asset_requires_the_parts_check(): void
    {
        $asset = $this->modified();

        $screen = Livewire::test(Assets\Discharge::class, ['asset' => $asset])
            ->assertSee('Memória: 16 GB (de fábrica: 8 GB)')
            ->assertSee('Troca de memória (outras peças: Fonte 500W)')
            ->set('reason', 'OBSOLETO')
            ->set('justification', self::JUSTIFICATION)
            ->set('document', $this->document())
            ->call('save')
            ->assertHasErrors('upgrade_parts_checked');

        $this->assertStillInCharge($asset);
        $this->assertNull($asset->fresh()->upgrade_parts_checked_at);

        $screen->set('upgrade_parts_checked', true)->call('save')->assertRedirect(route('assets.edit', $asset));

        $asset->refresh();
        $this->assertSame(AssetStatus::BAIXADO, $asset->status);
        $this->assertNotNull($asset->upgrade_parts_checked_at);
        $this->assertSame($this->admin->id, $asset->upgrade_parts_checked_by);
    }

    public function test_unmodified_asset_records_no_parts_check(): void
    {
        $this->discharge($asset = $this->asset(), ['parts' => true]);

        $this->assertNull($asset->fresh()->upgrade_parts_checked_at);
    }

    public function test_wrong_registration_is_discharged_with_the_same_proof(): void
    {
        $asset = $this->asset();
        Livewire::test(Assets\Discharge::class, ['asset' => $asset])->assertSee('Cadastro indevido (duplicado ou errado)');

        try {
            $this->discharge($asset, ['reason' => 'CADASTRO_INDEVIDO', 'document' => null]);
            $this->fail('descarregou sem documento');
        } catch (ValidationException) {
            $this->assertStillInCharge($asset);
        }

        $this->assertSame(DischargeReason::CADASTRO_INDEVIDO, $this->discharge($asset, ['reason' => 'CADASTRO_INDEVIDO'])->fresh()->reason);
    }

    public function test_wrong_registration_releases_its_numbers_to_the_right_one(): void
    {
        $wrong = $this->asset(['name' => 'Cadastro errado', 'patrimony_number' => '700100', 'serial_number' => 'SN-700']);
        $right = $this->asset(['name' => 'Cadastro certo', 'patrimony_number' => null, 'serial_number' => null]);
        $custody = app(CustodyService::class)->create(['user_id' => $this->admin->id, 'checkout_date' => now()->toDateString()], [$wrong->id]);
        app(CustodyService::class)->checkin($custody, 'Item trocado');

        Livewire::test(Assets\Edit::class, ['asset' => $right])
            ->set('patrimony_number', '700100')->set('serial_number', 'SN-700')->call('save')
            ->assertHasErrors('serial_number');

        $discharge = $this->discharge($wrong, ['reason' => 'CADASTRO_INDEVIDO']);

        $wrong->refresh();
        $this->assertSame([null, null, AssetStatus::BAIXADO], [$wrong->patrimony_number, $wrong->serial_number, $wrong->status]);
        $correction = AssetCorrection::sole();
        $this->assertEquals(['patrimony_number' => ['old' => '700100', 'new' => null], 'serial_number' => ['old' => 'SN-700', 'new' => null]], $correction->corrected_fields);
        $this->assertSame([$wrong->id, $this->admin->id, self::JUSTIFICATION, $discharge->document_path],
            [$correction->asset_id, $correction->user_id, $correction->justification, $correction->document_path]);

        Livewire::test(Assets\Edit::class, ['asset' => $right->fresh()])
            ->set('patrimony_number', '700100')->set('serial_number', 'SN-700')->call('save')->assertHasNoErrors();
        $this->assertSame(['700100', 'SN-700'], [$right->fresh()->patrimony_number, $right->fresh()->serial_number]);

        // O número antigo continua à vista em quem o perdeu, e a devolução selada continua valendo.
        $this->get(route('assets.edit', $wrong))->assertOk()->assertSee('Números liberados')->assertSee('700100')->assertSee('SN-700');
        $this->assertSame(SealStatus::AUTENTICO, CustodyReturn::sole()->status());
        $sheet = null;
        View::composer('reports.pdf.asset-sheet', function ($view) use (&$sheet) {
            $sheet = $view->getData()['discharge']->releasedNumbers();
        });
        $this->get(route('assets.sheet', $wrong))->assertOk();
        $this->assertSame('BMP (patrimônio): 700100 · Número de Série: SN-700', $sheet);
    }

    public function test_real_discharge_keeps_the_numbers_taken_and_the_message_says_by_whom(): void
    {
        $gone = $this->asset(['name' => 'Servidor antigo', 'patrimony_number' => '700200', 'serial_number' => 'SN-701']);
        $this->discharge($gone, ['reason' => 'OBSOLETO']);

        $this->assertSame(['700200', 'SN-701'], [$gone->fresh()->patrimony_number, $gone->fresh()->serial_number]);
        $this->assertSame(0, AssetCorrection::count());
        $this->assertNull(AssetDischarge::sole()->releasedNumbers());
        Livewire::test(Assets\Create::class)
            ->set('name', 'Novo')->set('category_id', $gone->category_id)->set('patrimony_number', '700200')->call('save')
            ->assertHasErrors('patrimony_number')
            ->assertSee('já está cadastrado em outro ativo')->assertSee('Servidor antigo')->assertSee($gone->qr_code)->assertSee('já descarregado');
        Livewire::test(Assets\Create::class)
            ->set('name', 'Novo')->set('category_id', $gone->category_id)->set('serial_number', 'SN-701')->call('save')
            ->assertHasErrors('serial_number');
    }

    /** O excluído de antes da descarga não aparece em lista nenhuma: não pode segurar a série. */
    public function test_serial_of_a_deleted_asset_is_free_on_the_screens_and_the_api(): void
    {
        foreach (['SN-A', 'SN-B', 'SN-C'] as $serial) {
            $this->asset(['serial_number' => $serial])->delete();
        }
        $blank = $this->asset(['serial_number' => null]);

        Livewire::test(Assets\Create::class)
            ->set('name', 'Novo')->set('category_id', $blank->category_id)->set('serial_number', 'SN-A')->call('save')->assertHasNoErrors();
        Livewire::test(Assets\Edit::class, ['asset' => $blank])->set('serial_number', 'SN-B')->call('save')->assertHasNoErrors();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/assets', [
            'name' => 'Pela API', 'qr_code' => 'QR-SERIE', 'status' => 'DISPONIVEL', 'serial_number' => 'SN-C',
            'category_id' => $blank->category_id, 'sector_id' => Sector::factory()->create()->id,
        ])->assertCreated();

        $this->assertSame(['SN-A', 'SN-B', 'SN-C'], Asset::orderBy('serial_number')->pluck('serial_number')->all());
    }

    public function test_released_numbers_do_not_return_to_the_discharged_asset(): void
    {
        $wrong = $this->asset(['patrimony_number' => '700300', 'serial_number' => 'SN-702']);
        $this->discharge($wrong, ['reason' => 'CADASTRO_INDEVIDO']);
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/assets/{$wrong->id}", ['patrimony_number' => '700300'])->assertUnprocessable()->assertJsonValidationErrors('patrimony_number');
        $this->putJson("/api/assets/{$wrong->id}", ['serial_number' => 'SN-702'])->assertUnprocessable()->assertJsonValidationErrors('serial_number');
        Livewire::test(Assets\Edit::class, ['asset' => $wrong->fresh()])
            ->assertSeeHtmlInOrder(['id="serial_number"', 'readonly', 'id="patrimony_number"', 'readonly'])
            ->set('notes', 'Observação')->call('save')->assertHasNoErrors();

        $this->assertNull($wrong->fresh()->patrimony_number);
        $this->assertNull($wrong->fresh()->serial_number);
    }

    public function test_wrong_registration_without_numbers_is_discharged_without_a_correction(): void
    {
        $this->discharge($this->asset(['patrimony_number' => null, 'serial_number' => null]), ['reason' => 'CADASTRO_INDEVIDO']);

        $this->assertSame(0, AssetCorrection::count());
        $this->assertSame(1, AssetDischarge::count());
    }

    public function test_asset_under_maintenance_can_be_discharged_and_only_once(): void
    {
        $this->discharge($asset = $this->asset(['status' => AssetStatus::MANUTENCAO]));

        $this->assertSame(AssetStatus::BAIXADO, $asset->fresh()->status);
        $this->get(route('assets.discharge', $asset))->assertRedirect(route('assets.edit', $asset));

        $this->expectException(ValidationException::class);
        $this->discharge($asset);
    }

    public function test_failure_leaves_neither_file_nor_status(): void
    {
        $asset = $this->asset(['patrimony_number' => '700400']);
        AssetDischarge::creating(fn () => throw new RuntimeException('falha ao gravar'));

        try {
            $this->discharge($asset, ['reason' => 'CADASTRO_INDEVIDO']);
            $this->fail('a falha foi engolida');
        } catch (RuntimeException) {
            $this->assertStillInCharge($asset);
            $this->assertSame('700400', $asset->fresh()->patrimony_number);
            $this->assertSame(0, AssetCorrection::count());
        }
    }

    /** Os outros caminhos que tirariam o ativo da carga sem a prova. */
    public function test_no_other_path_removes_an_asset_from_the_charge(): void
    {
        Sanctum::actingAs($this->admin);
        $asset = $this->asset();

        $this->putJson("/api/assets/{$asset->id}", ['status' => 'BAIXADO', 'upgrade_parts_checked' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->deleteJson("/api/assets/{$asset->id}")->assertUnprocessable()->assertJsonValidationErrors('asset');
        $this->postJson('/api/assets', [
            'name' => 'Já baixado', 'qr_code' => 'QR-BAIXADO', 'status' => 'BAIXADO',
            'category_id' => $asset->category_id, 'sector_id' => Sector::factory()->create()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('status');

        Livewire::test(Assets\Edit::class, ['asset' => $asset])
            ->assertDontSeeHtml('<option value="BAIXADO">')
            ->set('status', 'BAIXADO')->call('save')->assertHasErrors('status');
        Livewire::test(Assets\Create::class)
            ->assertDontSeeHtml('<option value="BAIXADO">')
            ->set('name', 'Já baixado')->set('category_id', $asset->category_id)
            ->set('status', 'BAIXADO')->call('save')->assertHasErrors('status');

        $this->assertFalse(method_exists(Assets\Index::class, 'delete'));
        $this->assertStillInCharge($asset);
        $this->assertNotSoftDeleted($asset);
        $this->assertSame(1, Asset::count());
    }

    public function test_discharged_asset_does_not_return_through_a_stale_form_or_the_api(): void
    {
        $asset = $this->asset();
        $stale = Livewire::test(Assets\Edit::class, ['asset' => $asset]);
        $this->discharge($asset);

        $stale->set('location', 'Depósito')->call('save')->assertHasErrors('status');
        Sanctum::actingAs($this->admin);
        $this->putJson("/api/assets/{$asset->id}", ['status' => 'DISPONIVEL'])->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->assertSame(AssetStatus::BAIXADO, $asset->fresh()->status);
    }

    public function test_only_who_could_delete_discharges_and_only_the_audit_also_opens_the_document(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $discharge = $this->discharge($this->asset());
        $asset = $this->asset();

        foreach (['operator' => 403, 'viewer' => 403, 'auditor' => 200] as $role => $document) {
            $user = User::factory()->create();
            $user->assignRole($role);
            $this->actingAs($user);

            $this->get(route('assets.discharge', $asset))->assertForbidden();
            $this->get(route('asset-discharges.document', $discharge))->assertStatus($document);
            $this->get(route('assets.index'))->assertOk()->assertDontSee(route('assets.discharge', $asset));
        }
    }

    public function test_the_discharge_is_never_changed_nor_deleted(): void
    {
        $discharge = $this->discharge($this->asset());

        foreach ([fn () => $discharge->update(['justification' => 'outra']), fn () => $discharge->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('a descarga foi alterada');
            } catch (LogicException) {
                $this->assertSame(self::JUSTIFICATION, AssetDischarge::sole()->justification);
            }
        }
    }

    public function test_discharged_asset_leaves_the_charge_but_stays_in_the_history(): void
    {
        $sector = Sector::factory()->create();
        [$found, $pending, $kept] = array_map(fn ($name) => $this->asset(['name' => $name, 'sector_id' => $sector->id]), ['Item conferido', 'Item pendente', 'Item na carga']);
        $custody = app(CustodyService::class)->create(['user_id' => $this->admin->id, 'checkout_date' => now()->toDateString()], [$found->id]);
        app(CustodyService::class)->checkin($custody);
        $inventory = InventoryRecord::factory()->create(['sector_id' => $sector->id, 'status' => 'Em Andamento', 'responsible_user_id' => $this->admin->id]);
        InventoryAsset::create(['inventory_id' => $inventory->id, 'asset_id' => $found->id]);
        MaintenanceRecord::factory()->create(['asset_id' => $pending->id, 'next_maintenance_date' => now()->subDay()]);
        MaintenanceRecord::factory()->create(['asset_id' => $pending->id, 'next_maintenance_date' => now()->addDay()]);

        $this->discharge($found);
        $this->discharge($pending);

        Livewire::test(Assets\Index::class)
            ->assertSee('Item na carga')->assertDontSee('Item pendente')
            ->set('status', 'BAIXADO')
            ->assertSee(['Item conferido', 'Item pendente'])->assertDontSee('Item na carga')
            ->set('status', 'TODOS')
            ->assertSee(['Item conferido', 'Item pendente', 'Item na carga'])
            ->set('status', 'INVENTADO')->assertSet('status', '');

        Livewire::test(Dashboard::class)
            ->assertViewHas('totalAssets', 1)
            ->assertViewHas('overdueMaintenances', fn ($records) => $records->isEmpty())
            ->assertViewHas('upcomingMaintenances', fn ($records) => $records->isEmpty());

        $listed = null;
        View::composer('reports.pdf.assets', function ($view) use (&$listed) {
            $listed = $view->getData()['assets']->pluck('name')->sort()->values()->all();
        });
        $this->get(route('reports.assets'))->assertOk();
        $this->assertSame(['Item na carga'], $listed);
        $this->get(route('reports.assets', ['status' => 'BAIXADO']))->assertOk();
        $this->assertSame(['Item conferido', 'Item pendente'], $listed);
        $this->get(route('reports.assets', ['status' => 'TODOS']))->assertOk();
        $this->assertSame(['Item conferido', 'Item na carga', 'Item pendente'], $listed);

        // O conferido continua no inventário; o pendente descarregado deixa de ser cobrado.
        $this->assertSame(['total' => 2, 'found' => 1, 'pending' => 1, 'uncatalogued' => 0], $inventory->fresh()->summary);
        $this->assertSame([$kept->id], $inventory->fresh()->pending_items->modelKeys());
        $report = null;
        View::composer('inventory.pdf', function ($view) use (&$report) {
            $report = [$view->getData()['foundAssets']->modelKeys(), $view->getData()['pendingAssets']->modelKeys()];
        });
        $this->get(route('inventory.pdf', $inventory))->assertOk();
        $this->assertSame([[$found->id], [$kept->id]], $report);

        Livewire::test(InventoryShow::class, ['inventory' => $inventory])
            ->assertViewHas('foundAssets', fn ($assets) => $assets->modelKeys() === [$found->id])
            ->assertViewHas('pendingAssets', fn ($assets) => $assets->modelKeys() === [$kept->id])
            ->set('selectAllPending', true)->assertSet('selectedPending', [(string) $kept->id])
            ->set('selectedPending', [(string) $pending->id])->call('bulkFind')
            ->set('qrCodeInput', $pending->qr_code)->call('findAsset')->assertHasErrors('qrCodeInput')
            ->assertSee('Este ativo foi descarregado');
        $this->assertSame(1, InventoryAsset::count());

        $this->get(route('custody.show', $custody))->assertOk()->assertSee('Item conferido');
        $this->get(route('assets.sheet', $found))->assertOk();
    }

    /** O inventário concluído é prova de que o item faltou: descarregar depois não apaga isso. */
    public function test_later_discharge_does_not_rewrite_a_concluded_inventory(): void
    {
        $sector = Sector::factory()->create();
        $inventory = fn () => InventoryRecord::factory()->create(['sector_id' => $sector->id, 'status' => 'Em Andamento', 'responsible_user_id' => $this->admin->id]);
        $gone = $this->asset(['name' => 'Já descarregado', 'sector_id' => $sector->id]);
        $missing = $this->asset(['name' => 'Não encontrado', 'sector_id' => $sector->id]);

        $this->discharge($gone);
        $this->travel(2)->days();
        $done = app(InventoryService::class)->complete($inventory());
        $this->discharge($missing);

        $report = null;
        View::composer('inventory.pdf', function ($view) use (&$report) {
            $report = $view->getData()['pendingAssets']->modelKeys();
        });

        foreach (['no mesmo dia', 'dias depois'] as $moment) {
            $this->assertSame(['total' => 1, 'found' => 0, 'pending' => 1, 'uncatalogued' => 0], $done->fresh()->summary, $moment);
            $this->get(route('inventory.pdf', $done))->assertOk();
            $this->assertSame([$missing->id], $report, $moment);
            Livewire::test(InventoryShow::class, ['inventory' => $done->fresh()])
                ->assertSee('Não encontrado')->assertDontSee('Já descarregado');
            $this->travel(5)->days();
        }

        // Aberto ou reaberto cobra só o que está na carga hoje.
        $this->assertCount(0, $inventory()->pending_items);
        $this->assertCount(0, app(InventoryService::class)->reopen($done->fresh(), 'Recontagem do setor')->pending_items);
    }
}
