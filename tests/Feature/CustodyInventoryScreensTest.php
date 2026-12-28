<?php

namespace Tests\Feature;

use App\Livewire\Custody\Create as CustodyCreate;
use App\Livewire\Custody\Edit as CustodyEdit;
use App\Livewire\Custody\Index as CustodyIndex;
use App\Livewire\Custody\Show as CustodyShow;
use App\Livewire\Inventory\Index as InventoryIndex;
use App\Livewire\Inventory\Show as InventoryShow;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\Sector;
use App\Models\UncataloguedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CustodyInventoryScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->adminUser());
    }

    public static function listings(): array
    {
        $cases = [];

        foreach (['', 'cautela_number', 'user_name', 'assets_count', 'checkout_date', 'checkin_date'] as $sort) {
            $cases["cautelas {$sort}"] = [CustodyIndex::class, 'custodyLogs', $sort];
        }

        foreach (['', 'commission_number', 'sector_name', 'responsible_user_name', 'start_date', 'status'] as $sort) {
            $cases["inventários {$sort}"] = [InventoryIndex::class, 'inventories', $sort];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('listings')]
    public function listings_sort_with_15_per_page_and_break_ties_by_id(string $component, string $key, string $sort): void
    {
        // Empate em quase tudo: só o desempate por id separa as páginas
        $user = User::factory()->create();
        $sector = Sector::factory()->create();

        if ($component === CustodyIndex::class) {
            CustodyLog::factory()->count(17)->create(['user_id' => $user->id, 'checkout_date' => '2026-01-10', 'checkin_date' => null, 'created_at' => now()]);
            $ids = CustodyLog::orderBy('id')->pluck('id');
        } else {
            InventoryRecord::factory()->count(17)->create(['sector_id' => $sector->id, 'responsible_user_id' => $user->id, 'start_date' => '2026-01-10', 'status' => 'Em Andamento', 'created_at' => now()]);
            $ids = InventoryRecord::orderBy('id')->pluck('id');
        }

        $list = Livewire::test($component)->set('sortField', $sort);
        $first = $list->viewData($key);
        $this->assertSame(15, $first->perPage());

        $seen = $first->pluck('id')->merge($list->call('gotoPage', 2)->viewData($key)->pluck('id'));

        $this->assertEqualsCanonicalizing($ids->all(), $seen->all());
    }

    #[Test]
    public function custody_sorts_by_holder_name_and_item_count(): void
    {
        $zeca = CustodyLog::factory()->create(['user_id' => User::factory()->create(['name' => 'Zeca'])->id]);
        $ana = CustodyLog::factory()->create(['user_id' => User::factory()->create(['name' => 'Ana'])->id]);
        $zeca->assets()->attach(Asset::factory()->create()->id);

        $list = Livewire::test(CustodyIndex::class)->call('sortBy', 'user_name');
        $this->assertSame([$ana->id, $zeca->id], $list->viewData('custodyLogs')->pluck('id')->all());

        $list->call('sortBy', 'assets_count')->call('sortBy', 'assets_count');
        $this->assertSame([$zeca->id, $ana->id], $list->viewData('custodyLogs')->pluck('id')->all());
    }

    #[Test]
    public function item_is_pluralized_in_portuguese(): void
    {
        $custody = CustodyLog::factory()->create();
        $custody->assets()->attach(Asset::factory()->create()->id);

        Livewire::test(CustodyIndex::class)->assertSee('1 item')->assertDontSee('1 itens');

        $custody->assets()->attach(Asset::factory()->create()->id);
        Livewire::test(CustodyIndex::class)->assertSee('2 itens')->assertDontSee('2 items');

        Livewire::test(CustodyCreate::class)
            ->assertSee('0 itens')
            ->set('selectedAssets', [1])->assertSee('1 item ')
            ->set('selectedAssets', [1, 2])->assertSee('2 itens')->assertDontSee('items ');
    }

    #[Test]
    public function new_custody_table_shows_every_column(): void
    {
        $view = File::get(resource_path('views/livewire/custody/create.blade.php'));

        $this->assertStringNotContainsString('overflow-hidden', $view);
        $this->assertStringNotContainsString('whitespace-nowrap', $view);

        Asset::factory()->create(['status' => 'DISPONIVEL', 'location' => 'Sala Cofre']);
        Livewire::test(CustodyCreate::class)->assertSeeHtml('data-label="Localização"')->assertSee('Sala Cofre');
    }

    #[Test]
    public function deletions_and_closing_ask_for_confirmation(): void
    {
        $custody = CustodyLog::factory()->create();
        $inventory = InventoryRecord::factory()->create(['status' => 'Em Andamento']);
        $item = UncataloguedItem::factory()->create(['inventory_id' => $inventory->id]);

        Livewire::test(CustodyEdit::class, ['custodyLog' => $custody])
            ->call('confirmClose')
            ->assertDispatched('open-confirm-close-modal')
            ->set('reason', 'Fim de uso')
            ->call('closeCustody')
            ->assertDispatched('close-confirm-close-modal');

        $custody = CustodyLog::factory()->create(); // a baixada acima já não pode ser excluída

        Livewire::test(CustodyIndex::class)
            ->call('confirmDelete', $custody->id)
            ->assertDispatched('open-confirm-delete-modal')
            ->call('delete')
            ->assertDispatched('close-confirm-delete-modal');

        Livewire::test(InventoryShow::class, ['inventory' => $inventory])
            ->call('confirmRemoveUncatalogued', $item->id)
            ->assertDispatched('open-confirm-remove-item-modal')
            ->assertSeeHtml('wire:click="removeUncatalogued('.$item->id.')"')
            ->call('removeUncatalogued', $item->id)
            ->assertDispatched('close-confirm-remove-item-modal')
            ->call('openFinalizeModal')
            ->assertDispatched('open-confirm-finalize-modal');

        Livewire::test(InventoryIndex::class)
            ->call('confirmDelete', $inventory->id)
            ->assertDispatched('open-confirm-delete-modal')
            ->assertSeeHtml('wire:click="delete('.$inventory->id.')"')
            ->call('delete', $inventory->id)
            ->assertDispatched('close-confirm-delete-modal');

        $this->assertModelMissing($custody);
        $this->assertModelMissing($item);
        $this->assertModelMissing($inventory);
    }

    #[Test]
    public function custody_document_and_checkin_windows_open_and_close(): void
    {
        $custody = CustodyLog::factory()->create();

        Livewire::test(CustodyShow::class, ['custodyLog' => $custody])
            ->call('openUploadModal')->assertDispatched('open-modal', 'upload-modal')
            ->call('openRemoveModal')->assertDispatched('open-confirm-remove-document-modal')
            ->call('openCheckinModal')->assertDispatched('open-confirm-checkin-modal')
            ->set('checkinJustification', 'Fim de uso')
            ->call('performCheckin')
            ->assertDispatched('close-confirm-checkin-modal');
    }

    #[Test]
    public function qr_reader_comes_from_npm_and_loads_on_demand(): void
    {
        $package = json_decode(File::get(base_path('package.json')), true);
        $this->assertSame('2.3.9', $package['dependencies']['html5-qrcode']);

        $this->assertStringContainsString("import('html5-qrcode')", File::get(resource_path('js/app.js')));

        $view = File::get(resource_path('views/livewire/inventory/show.blade.php'));
        $this->assertStringNotContainsString('unpkg', $view);
        $this->assertStringContainsString('window.loadQrScanner()', $view);
    }
}
