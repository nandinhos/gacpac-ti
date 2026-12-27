<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Custody\Create as CustodyCreate;
use App\Livewire\Maintenance\Create;
use App\Livewire\Maintenance\Index;
use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Services\CustodyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Cautela aberta não trava a manutenção sem saída: a baixa é feita na mesma tela, e a cautela nova
 * parte da anterior.
 */
class MaintenanceCustodyFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $holder;

    private Asset $computer;

    private Asset $monitor;

    private CustodyLog $custody;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs($this->adminUser());

        $this->holder = User::factory()->create(['name' => 'Militar da cautela']);
        $this->computer = $this->asset(['type' => 'NOTEBOOK', 'name' => 'Notebook do upgrade']);
        $this->monitor = $this->asset(['type' => 'MONITOR', 'name' => 'Monitor da mesma cautela']);
        $this->custody = app(CustodyService::class)->create(
            ['user_id' => $this->holder->id, 'checkout_date' => now()->toDateString()],
            [$this->computer->id, $this->monitor->id],
        );
    }

    private function asset(array $attributes): Asset
    {
        return Asset::factory()->create($attributes + ['status' => AssetStatus::DISPONIVEL, 'category_id' => Category::factory()]);
    }

    private function form()
    {
        return Livewire::test(Create::class, ['asset' => $this->computer->fresh()])
            ->set('description', 'Troca de memória')
            ->set('performed_by', 'Seção de TI')
            ->set('is_upgrade', true)
            ->set('values.MEMORIA', '32 GB')
            ->set('photosAfter', [UploadedFile::fake()->image('depois.jpg')]);
    }

    public function test_form_warns_about_the_open_custody_and_everything_it_returns(): void
    {
        Livewire::test(Create::class, ['asset' => $this->computer->fresh()])
            ->assertSee($this->custody->cautela_number)
            ->assertSee('Registrar devolução')
            ->call('openCustodyCheckin')
            ->assertDispatched('open-confirm-custody-checkin')
            ->assertSee('Militar da cautela')
            ->assertSee('Monitor da mesma cautela')
            ->assertSee('Atenção: esta cautela tem mais 1 item')
            ->assertSet('returnIds', [])
            ->assertSee('Devolver este item e continuar')
            ->set('returnIds', [(string) $this->monitor->id])
            ->assertSee('Devolver os 2 itens e continuar')
            ->assertSee('Tudo será devolvido e a cautela será baixada.')
            ->assertSee('Manter a cautela');
    }

    public function test_custody_with_a_single_item_has_no_warning_about_others(): void
    {
        app(CustodyService::class)->checkin($this->custody);
        app(CustodyService::class)->create(
            ['user_id' => $this->holder->id, 'checkout_date' => now()->toDateString()],
            [$this->computer->id],
        );

        Livewire::test(Create::class, ['asset' => $this->computer->fresh()])
            ->call('openCustodyCheckin')
            ->assertDontSee('Atenção: esta cautela tem mais')
            ->assertSee('É o único item com o militar');
    }

    public function test_refused_save_opens_the_checkin_and_the_form_continues_where_it_stopped(): void
    {
        $form = $this->form()
            ->call('save')
            ->assertHasErrors('asset')
            ->assertDispatched('open-confirm-custody-checkin')
            ->assertSet('checkinReason', 'Devolução para upgrade')
            ->call('checkinCustody')
            ->assertHasNoErrors()
            ->assertDispatched('close-confirm-custody-checkin')
            ->assertSee('A cautela '.$this->custody->cautela_number.' continua aberta com 1 item.')
            ->assertSet('description', 'Troca de memória')
            ->assertSet('values.MEMORIA', '32 GB');

        // O erro que motivou a mudança: o monitor não pode voltar junto sem ninguém pedir.
        $this->assertNull($this->custody->fresh()->checkin_date);
        $this->assertSame(AssetStatus::EM_USO, $this->monitor->fresh()->status);
        $this->assertSame('Devolução para upgrade', $this->custody->assets()->find($this->computer->id)->pivot->return_reason);
        $this->assertDatabaseCount('maintenance_records', 0);

        $form->call('save')->assertHasNoErrors();

        $record = MaintenanceRecord::sole();
        $this->assertTrue($record->is_upgrade);
        $this->assertSame(1, $record->photos()->count());
        $this->assertSame(AssetStatus::MANUTENCAO, $this->computer->fresh()->status);
    }

    public function test_checkin_needs_a_reason_and_a_custody_still_open(): void
    {
        $form = $this->form()->call('openCustodyCheckin')
            ->set('checkinReason', '')->call('checkinCustody')->assertHasErrors('checkinReason');
        $this->assertNull($this->custody->fresh()->checkin_date);

        app(CustodyService::class)->checkin($this->custody, 'Baixada por outra pessoa');

        $form->set('checkinReason', 'Devolução para upgrade')->call('checkinCustody')
            ->assertHasErrors('custody')
            ->assertSee('Esta cautela já foi baixada.');
        $this->assertStringNotContainsString('Devolução para upgrade', $this->custody->fresh()->notes);
    }

    public function test_item_of_another_custody_is_refused(): void
    {
        $foreign = $this->asset(['name' => 'Item alheio']);
        app(CustodyService::class)->create(['user_id' => $this->holder->id, 'checkout_date' => now()->toDateString()], [$foreign->id]);

        foreach ([[$foreign->id], ['texto'], [['x']]] as $ids) {
            $this->form()->call('openCustodyCheckin')->set('returnIds', $ids)->call('checkinCustody')->assertHasErrors('assetIds');
        }

        $this->assertSame(AssetStatus::EM_USO, $foreign->fresh()->status);
        $this->assertSame(2, $this->custody->heldAssets()->count());
    }

    public function test_who_cannot_edit_custody_sees_the_reason_but_not_the_button(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('maintenance.create', 'web'));
        $this->actingAs($user);

        $form = Livewire::test(Create::class, ['asset' => $this->computer->fresh()])
            ->assertSee($this->custody->cautela_number)
            ->assertDontSee('Registrar devolução');
        $form->call('openCustodyCheckin')->assertForbidden();

        $this->assertNull($this->custody->fresh()->checkin_date);
    }

    public function test_concluding_offers_a_new_custody_with_the_same_holder_and_items(): void
    {
        $this->form()->call('openCustodyCheckin')->set('returnIds', [$this->monitor->id])->call('checkinCustody')->call('save');
        $this->assertNotNull($this->custody->fresh()->checkin_date);

        $url = e(route('custody.create', ['anterior' => $this->custody->id, 'ativo' => $this->computer->id]));
        Livewire::test(Index::class, ['asset' => $this->computer->fresh()])
            ->assertDontSee('Emitir cautela nova')
            ->call('conclude')
            ->assertSee('Emitir cautela nova')
            ->assertSeeHtml($url);

        Livewire::withQueryParams(['anterior' => $this->custody->id, 'ativo' => $this->computer->id])->test(CustodyCreate::class)
            ->assertSet('user_id', $this->holder->id)
            ->assertSet('selectedAssets', [$this->computer->id, $this->monitor->id])
            ->assertSee('Monitor da mesma cautela')
            ->call('save')
            ->assertHasNoErrors();

        $new = CustodyLog::latest('id')->first();
        $this->assertNotSame($this->custody->id, $new->id);
        $this->assertStringContainsString('32 GB', $new->assets()->find($this->computer->id)->pivot->configuration);
    }

    public function test_new_custody_skips_what_is_not_available_and_ignores_an_invalid_origin(): void
    {
        // Ainda aberta: não é origem de uma cautela nova.
        foreach ([$this->custody->id, 999999, 'texto', ['x']] as $origin) {
            Livewire::withQueryParams(['anterior' => $origin])->test(CustodyCreate::class)
                ->assertOk()->assertSet('user_id', null)->assertSet('selectedAssets', []);
        }

        app(CustodyService::class)->checkin($this->custody);
        $this->monitor->update(['status' => AssetStatus::MANUTENCAO]);

        Livewire::withQueryParams(['anterior' => $this->custody->id])->test(CustodyCreate::class)
            ->assertSet('selectedAssets', [$this->computer->id])
            ->assertSee('Ficou de fora, por não estar disponível: Monitor da mesma cautela');
    }

    public function test_new_custody_comes_from_the_last_return_and_not_from_the_newest_custody(): void
    {
        $otherHolder = User::factory()->create();
        $keyboard = $this->asset(['name' => 'Teclado']);
        $service = app(CustodyService::class);
        $service->returnAssets($this->custody, [$this->computer->id], 'Passa para outro militar');
        $newer = $service->create(['user_id' => $otherHolder->id, 'checkout_date' => now()->toDateString()], [$this->computer->id, $keyboard->id]);

        // Volta para uma cautela mais antiga que a última: vale quem devolveu por último.
        $older = CustodyLog::factory()->create(['id' => $this->custody->id - 1, 'user_id' => $this->holder->id, 'checkin_date' => null]);
        $this->travel(1)->minutes();
        $service->returnAssets($newer, [$this->computer->id], 'Emprestado por engano');
        $service->addAsset($older, $this->computer->id, 'Faltou na emissão');
        $this->travel(1)->minutes();

        $this->form()->call('openCustodyCheckin')->call('checkinCustody')->call('save')->assertHasNoErrors();

        Livewire::test(Index::class, ['asset' => $this->computer->fresh()])
            ->call('conclude')
            ->assertSet('previousCustodyId', $older->id);
    }

    public function test_old_return_does_not_offer_a_new_custody(): void
    {
        app(CustodyService::class)->checkin($this->custody);
        $this->custody->update(['checkin_date' => now()->subMonth()]);
        $this->custody->assets()->updateExistingPivot($this->computer->id, ['returned_at' => now()->subMonth()]);
        $this->form()->call('save')->assertHasNoErrors();

        Livewire::test(Index::class, ['asset' => $this->computer->fresh()])
            ->call('conclude')
            ->assertDontSee('Emitir cautela nova');
    }
}
