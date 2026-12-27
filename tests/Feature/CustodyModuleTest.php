<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Custody\Create;
use App\Livewire\Custody\Edit;
use App\Livewire\Custody\Index;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustodyModuleTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function custody_index_page_is_displayed()
    {
        $user = $this->adminUser();

        Livewire::actingAs($user)
            ->test(Index::class)
            ->assertStatus(200)
            ->assertSee(__('Nova Cautela'));
    }

    #[Test]
    public function can_create_custody_with_available_assets()
    {
        $user = $this->adminUser();
        $militaryUser = User::factory()->create();
        $asset = Asset::factory()->create(['status' => 'DISPONIVEL']);

        Livewire::actingAs($user)
            ->test(Create::class)
            ->set('user_id', $militaryUser->id)
            ->set('checkout_date', '2025-01-01')
            ->set('selectedAssets', [$asset->id])
            ->set('notes', 'Test Note')
            ->call('save')
            ->assertRedirect(route('custody.show', CustodyLog::sole()));

        $this->assertDatabaseHas('custody_logs', [
            'user_id' => $militaryUser->id,
            'notes' => 'Test Note',
        ]);

        $this->assertDatabaseHas('custody_assets', [
            'asset_id' => $asset->id,
        ]);

        // Verify asset status updated
        $this->assertSame(AssetStatus::EM_USO, $asset->fresh()->status);
        $this->assertEquals($militaryUser->id, $asset->fresh()->custodian_user_id);
    }

    #[Test]
    public function cannot_create_custody_with_unavailable_assets()
    {
        $user = $this->adminUser();
        $militaryUser = User::factory()->create();
        $asset = Asset::factory()->create(['status' => 'EM_USO']);

        $component = Livewire::actingAs($user)
            ->test(Create::class)
            ->set('user_id', $militaryUser->id)
            ->set('checkout_date', '2025-01-01')
            ->set('selectedAssets', [$asset->id])
            ->call('save')
            ->assertHasErrors(['selectedAssets']);

        $this->assertSame(
            'Um ou mais itens selecionados não estão mais disponíveis.',
            $component->errors()->first('selectedAssets')
        );
        $this->assertDatabaseCount('custody_logs', 0);
    }

    #[Test]
    public function can_add_asset_to_open_custody()
    {
        $user = $this->adminUser();
        $custody = CustodyLog::factory()->create();
        $asset = Asset::factory()->create(['status' => 'DISPONIVEL']);

        Livewire::actingAs($user)
            ->test(Edit::class, ['custodyLog' => $custody])
            ->call('confirmAdd', $asset->id)
            ->set('reason', 'Faltou na emissão')
            ->call('addAsset')
            ->assertHasNoErrors();

        $this->assertTrue($custody->assets->contains($asset));
        $this->assertSame(AssetStatus::EM_USO, $asset->fresh()->status);
    }

    #[Test]
    public function can_return_asset_from_open_custody()
    {
        $user = $this->adminUser();
        $custody = CustodyLog::factory()->create();
        $asset = Asset::factory()->create(['status' => 'EM_USO', 'custodian_user_id' => $custody->user_id]);
        $custody->assets()->attach($asset);

        Livewire::actingAs($user)
            ->test(Edit::class, ['custodyLog' => $custody])
            ->call('confirmReturn', $asset->id)
            ->set('reason', 'Fim de uso')
            ->call('returnAsset')
            ->assertHasNoErrors();

        $this->assertTrue($custody->assets->contains($asset));
        $this->assertSame(0, $custody->heldAssets()->count());
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
        $this->assertNull($asset->fresh()->custodian_user_id);
    }

    #[Test]
    public function can_close_custody()
    {
        $user = $this->adminUser();
        $custody = CustodyLog::factory()->create(['checkin_date' => null]);
        $asset = Asset::factory()->create(['status' => 'EM_USO', 'custodian_user_id' => $custody->user_id]);
        $custody->assets()->attach($asset);

        Livewire::actingAs($user)
            ->test(Edit::class, ['custodyLog' => $custody])
            ->set('reason', 'Fim de uso')
            ->call('closeCustody')
            ->assertRedirect(route('custody.show', $custody));

        $this->assertNotNull($custody->fresh()->checkin_date);
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
        $this->assertNull($asset->fresh()->custodian_user_id);
    }

    #[Test]
    public function asset_checkbox_does_not_trigger_the_row_toggle()
    {
        Asset::factory()->create(['status' => 'DISPONIVEL']);

        // Sem o .stop, o clique marca pelo wire:model e a linha desmarca em seguida
        Livewire::actingAs($this->adminUser())
            ->test(Create::class)
            ->assertSeeHtml('x-on:click.stop wire:model.live="selectedAssets"');
    }

    #[Test]
    public function removing_an_asset_from_the_selection_keeps_a_list()
    {
        Livewire::actingAs($this->adminUser())
            ->test(Create::class)
            ->set('selectedAssets', [1, 2, 3])
            ->call('toggleAsset', 1)
            ->assertSet('selectedAssets', [2, 3], true);
    }

    #[Test]
    public function non_numeric_identifiers_return_not_found()
    {
        $this->actingAs($this->adminUser());

        foreach (['/assets/abc/edit', '/custody/abc', '/inventory/abc', '/sectors/abc', '/categories/abc/edit', '/admin/users/abc'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }
}
