<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Assets;
use App\Livewire\Custody;
use App\Livewire\Maintenance;
use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use App\Services\CustodyService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class CustodyRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $holder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->adminUser();
        $this->holder = User::factory()->create();
        $this->actingAs($this->admin);
    }

    private function available(): Asset
    {
        return Asset::factory()->create(['status' => AssetStatus::DISPONIVEL]);
    }

    private function open(Asset ...$assets): CustodyLog
    {
        return app(CustodyService::class)->create(
            ['user_id' => $this->holder->id, 'checkout_date' => now()->toDateString()],
            array_map(fn (Asset $a) => $a->id, $assets),
        );
    }

    private function assertHeld(Asset $asset): void
    {
        $this->assertSame(AssetStatus::EM_USO, $asset->fresh()->status);
        $this->assertSame($this->holder->id, $asset->fresh()->custodian_user_id);
    }

    private function assertFree(Asset $asset): void
    {
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
        $this->assertNull($asset->fresh()->custodian_user_id);
    }

    private function payload(Asset ...$assets): array
    {
        return [
            'userId' => $this->holder->id,
            'checkoutDate' => now()->toDateString(),
            'assetIds' => array_map(fn (Asset $a) => $a->id, $assets),
        ];
    }

    public function test_api_index_and_show_return_the_custody(): void
    {
        $custody = $this->open($asset = $this->available());

        $this->getJson('/api/custody')->assertOk()->assertJsonPath('data.0.id', $custody->id);
        $this->getJson("/api/custody/{$custody->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $custody->id)
            ->assertJsonPath('data.cautela_number', $custody->cautela_number)
            ->assertJsonPath('data.assets.0.id', $asset->id);
    }

    public function test_api_store_hands_over_the_assets_and_numbers_the_custody(): void
    {
        $asset = $this->available();

        $this->postJson('/api/custody', ['cautelaNumber' => 'QUALQUER'] + $this->payload($asset, $asset))
            ->assertCreated()
            ->assertJsonPath('data.cautela_number', '001/GAC-PAC/'.now()->year);

        $this->assertHeld($asset);
        $this->assertDatabaseCount('custody_assets', 1);
    }

    public function test_api_store_refuses_unavailable_asset_and_changes_nothing(): void
    {
        $free = $this->available();
        $busy = Asset::factory()->create(['status' => AssetStatus::MANUTENCAO]);

        $this->postJson('/api/custody', $this->payload($free, $busy))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assetIds');

        $this->assertDatabaseCount('custody_logs', 0);
        $this->assertFree($free);
    }

    public function test_api_update_changes_the_custody(): void
    {
        $custody = $this->open($this->available());

        $this->putJson("/api/custody/{$custody->id}", ['notes' => 'Nova nota', 'termUrl' => 'termo.pdf', 'term_url' => 'x'])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Nova nota')
            ->assertJsonPath('data.term_url', 'termo.pdf');

        // Campo fora da validação não grava
        $this->putJson("/api/custody/{$custody->id}", ['checkin_date' => now()->toDateString()])->assertOk();
        $this->assertNull($custody->fresh()->checkin_date);
    }

    public function test_api_checkin_releases_the_assets_and_refuses_a_second_time(): void
    {
        $custody = $this->open($asset = $this->available());

        $this->putJson("/api/custody/{$custody->id}/checkin")->assertOk()->assertJsonPath('data.status', 'Baixada');
        $this->assertFree($asset);
        $closedAt = $custody->fresh()->checkin_date;

        $second = $this->open($asset);
        $this->travel(1)->days();

        $this->putJson("/api/custody/{$custody->id}/checkin")->assertUnprocessable()->assertJsonValidationErrors('custody');
        $this->assertEquals($closedAt, $custody->fresh()->checkin_date);
        $this->assertHeld($asset);
        $this->assertNull($second->fresh()->checkin_date);
    }

    public function test_api_destroy_releases_only_the_assets_of_an_open_custody(): void
    {
        $custody = $this->open($asset = $this->available());
        $other = $this->open($otherAsset = $this->available());

        $this->deleteJson("/api/custody/{$custody->id}")->assertOk();

        $this->assertModelMissing($custody);
        $this->assertModelExists($other);
        $this->assertFree($asset);
        $this->assertHeld($otherAsset);
    }

    public function test_closed_custody_is_not_deleted_and_the_asset_stays_with_the_current_holder(): void
    {
        $old = $this->open($asset = $this->available());
        app(CustodyService::class)->checkin($old);
        $this->open($asset);

        $this->deleteJson("/api/custody/{$old->id}")->assertUnprocessable()->assertJsonValidationErrors('custody');

        $this->assertModelExists($old);
        $this->assertHeld($asset);
    }

    public function test_api_next_number_follows_the_last_one_of_the_year(): void
    {
        CustodyLog::factory()->create(['cautela_number' => '999/GAC-PAC/'.now()->year]);
        CustodyLog::factory()->create(['cautela_number' => '1000/GAC-PAC/'.now()->year]);
        CustodyLog::factory()->create(['cautela_number' => '5000/GAC-PAC/2000']);

        $this->getJson('/api/custody/utils/next-number')->assertOk()->assertJsonPath('number', '1001/GAC-PAC/'.now()->year);
    }

    public function test_web_and_api_share_the_number_sequence(): void
    {
        Livewire::test(Custody\Create::class)
            ->set('user_id', $this->holder->id)
            ->set('selectedAssets', [$this->available()->id])
            ->call('save')
            ->assertRedirect(route('custody.show', CustodyLog::sole()));

        $this->postJson('/api/custody', $this->payload($this->available()))->assertCreated();

        $year = now()->year;
        $this->assertSame(["001/GAC-PAC/{$year}", "002/GAC-PAC/{$year}"], CustodyLog::orderBy('id')->pluck('cautela_number')->all());
    }

    /** Uma segunda conexão não consegue a trava do número enquanto a criação não terminar. */
    public function test_number_generation_is_locked_until_commit(): void
    {
        config(['database.connections.other' => config('database.connections.'.DB::getDefaultConnection())]);
        $this->open($this->available());

        $free = DB::connection('other')
            ->selectOne("select pg_try_advisory_xact_lock(hashtext('custody_logs.cautela_number')) as free")
            ->free;
        DB::purge('other');

        $this->assertFalse((bool) $free);
    }

    public function test_adding_an_unavailable_asset_on_screen_is_refused(): void
    {
        $custody = $this->open($this->available());
        $busy = Asset::factory()->create(['status' => AssetStatus::BAIXADO]);

        Livewire::test(Custody\Edit::class, ['custodyLog' => $custody])
            ->call('confirmAdd', $busy->id)
            ->set('reason', 'Faltou na emissão')
            ->call('addAsset')
            ->assertHasErrors('assetIds')
            ->assertSee('não estão mais disponíveis');

        $this->assertSame(1, $custody->assets()->count());
        $this->assertSame(AssetStatus::BAIXADO, $busy->fresh()->status);
    }

    public function test_closed_custody_cannot_be_changed_or_closed_again_on_screen(): void
    {
        $custody = $this->open($asset = $this->available());
        $edit = Livewire::test(Custody\Edit::class, ['custodyLog' => $custody]);
        $show = Livewire::test(Custody\Show::class, ['custodyLog' => $custody]);

        app(CustodyService::class)->checkin($custody);
        $second = $this->open($asset);

        $reason = 'Tentativa repetida';
        $edit->call('confirmClose')->set('reason', $reason)->call('closeCustody')->assertHasErrors('custody');
        $edit->call('confirmReturn', $asset->id)->set('reason', $reason)->call('returnAsset')->assertHasErrors('custody');
        $edit->call('confirmAdd', $this->available()->id)->set('reason', $reason)->call('addAsset')->assertHasErrors('custody');
        $show->set('checkinJustification', 'Devolução repetida')->call('performCheckin')
            ->assertHasErrors('custody')
            ->assertSee('Esta cautela já foi baixada.');

        $this->assertSame(1, $custody->assets()->count());
        $this->assertHeld($asset);
        $this->assertNull($second->fresh()->checkin_date);
    }

    public function test_delete_button_of_the_list_removes_the_custody(): void
    {
        $custody = $this->open($asset = $this->available());

        Livewire::test(Custody\Index::class)->call('delete', $custody->id);

        $this->assertModelMissing($custody);
        $this->assertFree($asset);
    }

    public function test_same_asset_cannot_be_linked_twice_to_a_custody(): void
    {
        $custody = $this->open($asset = $this->available());

        $this->expectException(QueryException::class);
        $custody->assets()->attach($asset->id);
    }

    public function test_maintenance_is_refused_for_asset_in_open_custody(): void
    {
        $this->open($asset = $this->available());

        Livewire::test(Maintenance\Create::class, ['asset' => $asset->fresh()])
            ->set('description', 'Troca de fonte')
            ->set('performed_by', 'Seção de TI')
            ->call('save')
            ->assertHasErrors('asset')
            ->assertSee('Este ativo está em uma cautela aberta.');

        $this->postJson("/api/assets/{$asset->id}/maintenance", [
            'type' => 'corretiva', 'date' => now()->toDateString(), 'description' => 'Troca de fonte',
        ])->assertUnprocessable()->assertJsonValidationErrors('asset');

        $this->assertDatabaseCount('maintenance_records', 0);
        $this->assertHeld($asset);
    }

    public function test_maintenance_is_accepted_after_the_custody_is_closed(): void
    {
        $custody = $this->open($asset = $this->available());
        app(CustodyService::class)->checkin($custody);

        Livewire::test(Maintenance\Create::class, ['asset' => $asset->fresh()])
            ->set('description', 'Troca de fonte')
            ->set('performed_by', 'Seção de TI')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(AssetStatus::MANUTENCAO, $asset->fresh()->status);
    }

    public function test_asset_in_open_custody_keeps_its_status_on_screen_and_api(): void
    {
        $asset = Asset::factory()->create(['status' => AssetStatus::DISPONIVEL, 'condition' => 'BOM', 'category_id' => Category::factory()]);
        $custody = $this->open($asset);

        foreach ([AssetStatus::DISPONIVEL, AssetStatus::BAIXADO] as $status) {
            Livewire::test(Assets\Edit::class, ['asset' => $asset->fresh()])
                ->set('status', $status->value)
                ->call('save')
                ->assertHasErrors('status')
                ->assertSee('Este ativo está em uma cautela aberta.');

            $this->putJson("/api/assets/{$asset->id}", ['status' => $status->value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('status');
        }
        $this->assertHeld($asset);

        // Os demais dados continuam editáveis durante a cautela
        Livewire::test(Assets\Edit::class, ['asset' => $asset->fresh()])
            ->set('location', 'Sala pela tela')->call('save')->assertHasNoErrors();
        $this->assertSame('Sala pela tela', $asset->fresh()->location);
        $sector = Sector::factory()->create();
        $this->putJson("/api/assets/{$asset->id}", ['sector_id' => $sector->id, 'status' => 'EM_USO'])->assertOk();
        $this->assertSame($sector->id, $asset->fresh()->sector_id);
        $this->assertHeld($asset);

        app(CustodyService::class)->checkin($custody);
        $this->putJson("/api/assets/{$asset->id}", ['status' => 'BAIXADO'])->assertOk();
        $this->assertSame(AssetStatus::BAIXADO, $asset->fresh()->status);
    }

    public function test_edit_form_opened_before_the_custody_does_not_free_the_asset(): void
    {
        $asset = Asset::factory()->create(['status' => AssetStatus::DISPONIVEL, 'condition' => 'BOM', 'category_id' => Category::factory()]);
        $form = Livewire::test(Assets\Edit::class, ['asset' => $asset]);
        $this->open($asset);

        $form->set('location', 'Outra sala')->call('save')->assertHasErrors('status');

        $this->assertHeld($asset);
    }

    public function test_asset_in_open_custody_cannot_be_deleted_on_screen_or_api(): void
    {
        $custody = $this->open($asset = $this->available());

        Livewire::test(Assets\Index::class)
            ->call('confirmDelete', $asset->id)
            ->call('delete')
            ->assertDispatched('close-confirm-delete-modal')
            ->assertSee('Este ativo está em uma cautela aberta.');
        $this->deleteJson("/api/assets/{$asset->id}")->assertUnprocessable()->assertJsonValidationErrors('asset');

        $this->assertNotSoftDeleted($asset);
        $this->assertHeld($asset);

        app(CustodyService::class)->checkin($custody);
        $this->deleteJson("/api/assets/{$asset->id}")->assertOk();
        $this->assertSoftDeleted($asset);
    }

    public function test_api_does_not_change_the_signed_term(): void
    {
        $custody = $this->open($this->available());
        $custody->update(['signed_term_url' => 'signed-documents/original.pdf']);

        foreach (['signed-documents/outro.pdf', '', null] as $value) {
            $this->putJson("/api/custody/{$custody->id}", ['notes' => 'x', 'signedTermUrl' => $value])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('signedTermUrl');
        }

        $this->assertSame('signed-documents/original.pdf', $custody->fresh()->signed_term_url);
        $this->assertNull($custody->fresh()->notes);
    }

    public function test_api_does_not_change_a_closed_custody(): void
    {
        $custody = $this->open($this->available());
        $custody->update(['term_url' => 'original.pdf']);
        $notes = app(CustodyService::class)->checkin($custody, 'Devolvido com a tela trincada')->notes;
        $this->assertStringContainsString('Devolvido com a tela trincada', $notes);

        foreach ([['notes' => 'Devolvido sem avarias'], ['notes' => null], ['termUrl' => 'outro.pdf']] as $data) {
            $this->putJson("/api/custody/{$custody->id}", $data)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('custody');
        }

        $this->assertSame($notes, $custody->fresh()->notes);
        $this->assertSame('original.pdf', $custody->fresh()->term_url);
    }

    public function test_api_maintenance_only_reaches_records_of_the_asset_in_the_url(): void
    {
        $asset = $this->available();
        $own = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'performed_by' => 'Oficina']);
        $foreign = MaintenanceRecord::factory()->create(['description' => 'Original', 'performed_by' => 'Oficina']);

        foreach (['', '?search=oficina', "?asset_id={$foreign->asset_id}"] as $query) {
            $this->assertSame([$own->id], $this->getJson("/api/assets/{$asset->id}/maintenance{$query}")->assertOk()->json('data.*.id'), $query);
        }

        $url = "/api/assets/{$asset->id}/maintenance/{$foreign->id}";
        $this->getJson($url)->assertNotFound();
        $this->putJson($url, ['description' => 'Trocada'])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame('Original', $foreign->fresh()->description);

        $url = "/api/assets/{$asset->id}/maintenance/{$own->id}";
        $this->getJson($url)->assertOk();
        $this->putJson($url, ['description' => 'Trocada'])->assertOk();
        $this->deleteJson($url)->assertOk();
    }
}
