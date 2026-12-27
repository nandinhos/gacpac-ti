<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Admin\Users\Show as UserShow;
use App\Livewire\Custody\Create;
use App\Livewire\Custody\Edit;
use App\Livewire\Custody\Index;
use App\Livewire\Custody\PrintCautela;
use App\Livewire\Custody\Show;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use App\Services\CustodyService;
use App\Services\DemoDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Retificação da cautela aberta: um item sai ou entra com justificativa, e nada some do histórico.
 */
class CustodyItemReturnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $holder;

    private Asset $notebook;

    private Asset $monitor;

    private CustodyLog $custody;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin = $this->adminUser());
        $this->holder = User::factory()->create();
        $this->notebook = $this->available('Notebook devolvido');
        $this->monitor = $this->available('Monitor que fica');
        $this->custody = $this->open($this->notebook, $this->monitor);
    }

    private function available(string $name): Asset
    {
        return Asset::factory()->create(['name' => $name, 'status' => AssetStatus::DISPONIVEL]);
    }

    private function open(Asset ...$assets): CustodyLog
    {
        return app(CustodyService::class)->create(
            ['user_id' => $this->holder->id, 'checkout_date' => now()->toDateString()],
            array_map(fn (Asset $asset) => $asset->id, $assets),
        );
    }

    private function giveBack(Asset ...$assets): void
    {
        app(CustodyService::class)->returnAssets($this->custody, array_map(fn (Asset $asset) => $asset->id, $assets), 'Entregue por engano');
    }

    private function edit()
    {
        return Livewire::test(Edit::class, ['custodyLog' => $this->custody->fresh()]);
    }

    public function test_returning_one_item_keeps_the_others_with_the_holder(): void
    {
        $this->edit()
            ->call('confirmReturn', $this->notebook->id)
            ->assertDispatched('open-confirm-return-item')
            ->assertSee('Só este item volta a ficar disponível.')
            ->set('reason', 'Entregue por engano')
            ->call('returnAsset')
            ->assertHasNoErrors()
            ->assertDispatched('close-confirm-return-item')
            ->assertSee('Item devolvido. Os outros continuam com o militar.')
            ->assertSee('Entregue por engano');

        $this->assertSame(AssetStatus::DISPONIVEL, $this->notebook->fresh()->status);
        $this->assertNull($this->notebook->fresh()->custodian_user_id);
        $this->assertSame(AssetStatus::EM_USO, $this->monitor->fresh()->status);
        $this->assertSame($this->holder->id, $this->monitor->fresh()->custodian_user_id);
        $this->assertNull($this->custody->fresh()->checkin_date);

        $pivot = $this->custody->assets()->find($this->notebook->id)->pivot;
        $this->assertNotNull($pivot->returned_at);
        $this->assertSame($this->admin->id, $pivot->returned_by);
        $this->assertSame('Entregue por engano', $pivot->return_reason);
    }

    public function test_return_and_addition_need_a_reason(): void
    {
        $extra = $this->available('Teclado esquecido');

        foreach (['', '    ', 'abc'] as $reason) {
            $this->edit()->call('confirmReturn', $this->notebook->id)->set('reason', $reason)->call('returnAsset')->assertHasErrors('reason');
            $this->edit()->call('confirmAdd', $extra->id)->set('reason', $reason)->call('addAsset')->assertHasErrors('reason');
            $this->edit()->call('confirmClose')->set('reason', $reason)->call('closeCustody')->assertHasErrors('reason');
        }

        $this->assertSame(2, $this->custody->heldAssets()->count());
        $this->assertSame(AssetStatus::DISPONIVEL, $extra->fresh()->status);
        $this->assertNull($this->custody->fresh()->checkin_date);
    }

    public function test_returning_the_last_item_closes_the_custody(): void
    {
        $this->giveBack($this->notebook);

        $this->edit()
            ->call('confirmReturn', $this->monitor->id)
            ->assertSee('Este é o último item com o militar')
            ->set('reason', 'Fim de uso')
            ->call('returnAsset')
            ->assertRedirect(route('custody.show', $this->custody));

        $this->assertNotNull($this->custody->fresh()->checkin_date);
        $this->assertStringContainsString('[BAIXA]', $this->custody->fresh()->notes);
    }

    public function test_added_item_records_who_and_why(): void
    {
        $extra = $this->available('Teclado esquecido');

        $this->edit()->call('confirmAdd', $extra->id)->set('reason', 'Faltou na emissão')->call('addAsset')
            ->assertHasNoErrors()
            ->assertSee('Imprima o termo de novo')
            ->assertSee('Faltou na emissão');

        $pivot = $this->custody->assets()->find($extra->id)->pivot;
        $this->assertSame($this->admin->id, $pivot->added_by);
        $this->assertSame('Faltou na emissão', $pivot->add_reason);
        $this->assertNull($this->custody->assets()->find($this->monitor->id)->pivot->added_by);
    }

    public function test_returned_item_cannot_be_returned_again_nor_rejoin_the_same_custody(): void
    {
        $this->giveBack($this->notebook);

        $this->edit()->set('searchAsset', 'Notebook')
            ->assertDontSeeHtml('wire:click="confirmAdd('.$this->notebook->id.')"');
        $this->edit()->call('confirmReturn', $this->notebook->id)->set('reason', 'De novo aqui')->call('returnAsset')->assertHasErrors('assetIds');
        $this->edit()->call('confirmAdd', $this->notebook->id)->set('reason', 'De novo aqui')->call('addAsset')
            ->assertHasErrors('assetIds')->assertSee('cautela nova');

        $this->assertSame('Entregue por engano', $this->custody->assets()->find($this->notebook->id)->pivot->return_reason);
    }

    public function test_later_checkin_and_deletion_do_not_touch_an_item_now_with_someone_else(): void
    {
        $this->giveBack($this->notebook);
        $firstReturn = $this->custody->assets()->find($this->notebook->id)->pivot->returned_at;
        $other = User::factory()->create();
        app(CustodyService::class)->create(['user_id' => $other->id, 'checkout_date' => now()->toDateString()], [$this->notebook->id]);

        $this->travel(1)->hours();
        app(CustodyService::class)->checkin($this->custody, 'Fim de uso');

        $this->assertSame($other->id, $this->notebook->fresh()->custodian_user_id);
        $this->assertSame(AssetStatus::DISPONIVEL, $this->monitor->fresh()->status);
        $this->assertSame($firstReturn, $this->custody->assets()->find($this->notebook->id)->pivot->returned_at);

        app(CustodyService::class)->delete($this->custody);
        $this->assertSame($other->id, $this->notebook->fresh()->custodian_user_id);
    }

    public function test_deleting_an_open_custody_spares_the_returned_item(): void
    {
        $this->giveBack($this->notebook);
        $second = $this->open($this->notebook);

        app(CustodyService::class)->delete($this->custody);

        $this->assertSame(AssetStatus::EM_USO, $this->notebook->fresh()->status);
        $this->assertSame(1, $second->heldAssets()->count());
        $this->assertSame(AssetStatus::DISPONIVEL, $this->monitor->fresh()->status);
    }

    public function test_only_the_held_item_is_still_blocked_by_the_custody(): void
    {
        $this->giveBack($this->notebook);

        $this->deleteJson("/api/assets/{$this->monitor->id}")->assertUnprocessable();
        $this->deleteJson("/api/assets/{$this->notebook->id}")->assertSuccessful();
    }

    public function test_screens_term_and_api_tell_the_returned_item_apart(): void
    {
        $this->giveBack($this->notebook);

        Livewire::test(Show::class, ['custodyLog' => $this->custody->fresh()])
            ->assertSee('Notebook devolvido')->assertSee('Devolvido em')->assertSee($this->admin->name.': Entregue por engano')
            ->assertSee('Devolver ou incluir item');
        Livewire::test(PrintCautela::class, ['custodyLog' => $this->custody->fresh()])->assertSee('TOTAL DE ITENS: 1');
        Livewire::test(Index::class)
            ->assertSee('1 item')->assertDontSee('2 itens')->assertSee('1 já devolvido')
            ->assertSee('Monitor que fica')->assertDontSee('Notebook devolvido');
        Livewire::test(UserShow::class, ['user' => $this->holder])->set('tab', 'custody')
            ->assertSee('Monitor que fica')->assertDontSee('Notebook devolvido');
        $this->assertSame([$this->monitor->id], $this->holder->currentCustodyAssets()->pluck('id')->all());

        $this->getJson("/api/custody/{$this->custody->id}")->assertOk()
            ->assertJsonCount(2, 'data.assets')
            ->assertJsonPath('data.returned_asset_ids', [$this->notebook->id]);
    }

    public function test_returned_item_leaves_the_list_of_what_the_holder_has(): void
    {
        $this->giveBack($this->notebook);

        foreach ([Show::class => 'Itens com o militar (1)', Edit::class => 'Itens com o militar (1)', PrintCautela::class => 'TOTAL DE ITENS: 1'] as $screen => $held) {
            Livewire::test($screen, ['custodyLog' => $this->custody->fresh()])
                ->assertSee($held)
                ->assertSeeInOrder(['Monitor que fica', 'já devolvid', 'Notebook devolvido']);
        }
    }

    public function test_closed_custody_lists_everything_it_had(): void
    {
        $this->giveBack($this->notebook);
        $this->giveBack($this->monitor);

        Livewire::test(Show::class, ['custodyLog' => $this->custody->fresh()])
            ->assertSee('Itens da cautela (2)')->assertDontSee('Itens já devolvidos')
            ->assertSeeInOrder(['01', 'Notebook devolvido', '02', 'Monitor que fica']);
        Livewire::test(PrintCautela::class, ['custodyLog' => $this->custody->fresh()])
            ->assertSee('TOTAL DE ITENS: 2')->assertDontSee('Material já devolvido');
        Livewire::test(Index::class)->assertSee('2 itens')->assertDontSee('já devolvido');
    }

    public function test_list_sorts_by_the_number_of_items_shown(): void
    {
        $this->giveBack($this->notebook);
        $two = $this->open($this->notebook, $this->available('Teclado'));

        $list = Livewire::test(Index::class)->call('sortBy', 'assets_count');
        $this->assertSame([$this->custody->id => 1, $two->id => 2], $list->viewData('custodyLogs')->pluck('assets_count', 'id')->all());
    }

    public function test_new_custody_brings_only_what_came_back_together(): void
    {
        $keyboard = $this->available('Teclado de outro dia');
        app(CustodyService::class)->addAsset($this->custody, $keyboard->id, 'Faltou na emissão');
        $this->giveBack($keyboard);
        $this->travel(1)->hours();
        $this->giveBack($this->notebook);

        Livewire::withQueryParams(['anterior' => $this->custody->id, 'ativo' => $this->notebook->id])->test(Create::class)
            ->assertSet('user_id', $this->holder->id)
            ->assertSet('selectedAssets', [$this->notebook->id])
            ->assertSet('notes', "Itens devolvidos da cautela {$this->custody->cautela_number}, que continua aberta com os demais.");

        foreach ([$this->monitor->id, 999999, 'texto', ['x']] as $asset) {
            Livewire::withQueryParams(['anterior' => $this->custody->id, 'ativo' => $asset])->test(Create::class)
                ->assertOk()->assertSet('selectedAssets', []);
        }
    }

    public function test_demo_cleanup_names_a_return_made_by_a_demo_user(): void
    {
        app(DemoDataService::class)->load();
        $this->giveBack($this->notebook);
        $demo = User::where('is_demo', true)->firstOrFail();
        $this->custody->assets()->updateExistingPivot($this->notebook->id, ['returned_by' => $demo->id]);

        $this->assertContains(
            "Cautela #{$this->custody->id} teve item devolvido ou incluído por um usuário de exemplo.",
            app(DemoDataService::class)->clear(),
        );
    }
}
