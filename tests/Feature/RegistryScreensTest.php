<?php

namespace Tests\Feature;

use App\Livewire\Categories\Index as CategoriesIndex;
use App\Livewire\Custody\Edit as CustodyEdit;
use App\Livewire\Maintenance\Index as MaintenanceIndex;
use App\Livewire\Photos\Index as PhotosIndex;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\UncataloguedItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

class RegistryScreensTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<SplFileInfo>
     */
    private function views(): array
    {
        $views = [new SplFileInfo(resource_path('views/livewire/dashboard.blade.php'), '', 'dashboard.blade.php')];

        foreach (['assets', 'maintenance', 'categories', 'sectors', 'photos', 'custody', 'inventory'] as $folder) {
            array_push($views, ...File::allFiles(resource_path("views/livewire/{$folder}")));
        }

        // Os documentos impressos têm layout próprio
        $views = array_values(array_filter($views, fn (SplFileInfo $view) => ! in_array($view->getFilename(), ['print-cautela.blade.php', 'print-return.blade.php'], true)));

        return $views;
    }

    #[Test]
    public function screens_have_no_indigo_nor_dark_classes(): void
    {
        foreach ($this->views() as $view) {
            $this->assertDoesNotMatchRegularExpression('/indigo-|\bdark:/', $view->getContents(), $view->getPathname());
        }
    }

    #[Test]
    public function screens_use_components_instead_of_native_markup(): void
    {
        foreach ($this->views() as $view) {
            $html = $view->getContents();
            $path = $view->getPathname();

            $this->assertDoesNotMatchRegularExpression('/<(select|textarea|table)\b|wire:confirm/', $html, $path);

            // Restam só as abas e o texto clicável da legenda, que não têm componente
            $expected = str_ends_with($path, 'assets/edit.blade.php') ? 5 : 0;
            $this->assertSame($expected, substr_count($html, '<button'), $path);
        }
    }

    #[Test]
    public function screens_render_with_data(): void
    {
        Storage::fake('local');
        $sector = Sector::factory()->create();
        $military = User::factory()->create(['sector_id' => $sector->id]);
        $asset = Asset::factory()->create(['sector_id' => $sector->id, 'is_modified' => true]);
        Storage::disk('local')->put('asset-photos/foto.jpg', 'x');
        AssetPhoto::factory()->create(['asset_id' => $asset->id, 'url' => 'asset-photos/foto.jpg', 'caption' => "Lado d'agua"]);
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true]);
        $category = Category::factory()->create();
        $custody = CustodyLog::factory()->create(['user_id' => $military->id]);
        $custody->assets()->attach($asset->id);
        $inventory = InventoryRecord::factory()->create(['sector_id' => $sector->id]);
        UncataloguedItem::factory()->create(['inventory_id' => $inventory->id]);

        $this->actingAs($this->adminUser());

        foreach ([
            route('dashboard'),
            route('assets.index'),
            route('assets.create'),
            route('assets.edit', $asset),
            route('assets.edit', ['asset' => $asset, 'tab' => 'fotos']),
            route('assets.edit', ['asset' => $asset, 'tab' => 'manutencao']),
            route('maintenance.index', $asset),
            route('maintenance.create', $asset),
            route('categories.index'),
            route('categories.create'),
            route('categories.edit', $category),
            route('sectors.index'),
            route('sectors.create'),
            route('sectors.edit', $sector),
            route('sectors.show', $sector),
            route('custody.index'),
            route('custody.create'),
            route('custody.show', $custody),
            route('inventory.index'),
            route('inventory.create'),
            route('inventory.show', $inventory),
        ] as $url) {
            // Componente Blade que sobra sem compilar aparece cru no HTML
            $this->get($url)->assertOk()->assertDontSee('<x-', false);
        }

        Livewire::test(PhotosIndex::class, ['asset' => $asset])->assertOk()->assertDontSeeHtml('<x-');
        Livewire::test(CustodyEdit::class, ['custodyLog' => $custody])->assertOk()->assertDontSeeHtml('<x-');
    }

    #[Test]
    public function deleting_category_and_maintenance_asks_for_confirmation(): void
    {
        $category = Category::factory()->create();
        $asset = Asset::factory()->create();
        $record = MaintenanceRecord::factory()->create(['asset_id' => $asset->id]);
        $this->actingAs($this->adminUser());

        Livewire::test(CategoriesIndex::class)
            ->call('confirmDelete', $category->id)
            ->assertDispatched('open-confirm-delete-modal')
            ->assertSeeHtml('wire:click="delete('.$category->id.')"')
            ->call('delete', $category->id)
            ->assertDispatched('close-confirm-delete-modal');

        Livewire::test(MaintenanceIndex::class, ['asset' => $asset])
            ->call('confirmDelete', $record->id)
            ->assertDispatched('open-confirm-delete-maintenance')
            ->assertSeeHtml('wire:click="delete('.$record->id.')"')
            ->call('delete', $record->id)
            ->assertDispatched('close-confirm-delete-maintenance');

        $this->assertSoftDeleted($category);
        $this->assertModelMissing($record);
    }

    #[Test]
    public function screens_do_not_hand_write_primary_buttons(): void
    {
        foreach ($this->views() as $view) {
            foreach (explode("\n", $view->getContents()) as $line) {
                $this->assertFalse(str_contains($line, 'bg-fab-blue') && str_contains($line, 'px-4'), $view->getPathname().': '.trim($line));
            }
        }
    }

    #[Test]
    public function screen_headers_use_the_page_header_component(): void
    {
        foreach ($this->views() as $view) {
            $this->assertStringNotContainsString('name="header"', $view->getContents(), $view->getPathname());

            if (! str_contains($view->getPathname(), '/partials/')) {
                $this->assertStringContainsString('<x-ui.page-header', $view->getContents(), $view->getPathname());
            }
        }
    }

    #[Test]
    public function lists_use_the_table_component_and_filters_wrap(): void
    {
        foreach (['assets/index', 'categories/index', 'sectors/index', 'maintenance/index', 'sectors/partials/asset-table', 'dashboard', 'custody/index', 'custody/create', 'custody/edit', 'custody/show', 'inventory/index', 'inventory/show'] as $view) {
            $this->assertStringContainsString('<x-ui.table', File::get(resource_path("views/livewire/{$view}.blade.php")), $view);
        }

        foreach (['assets', 'categories', 'sectors', 'maintenance', 'custody', 'inventory'] as $folder) {
            $this->assertStringContainsString('flex flex-wrap', File::get(resource_path("views/livewire/{$folder}/index.blade.php")), $folder);
        }
    }

    #[Test]
    public function screens_leave_outer_spacing_to_the_layout(): void
    {
        foreach ($this->views() as $view) {
            $this->assertDoesNotMatchRegularExpression('/\bpy-12\b|max-w-7xl/', $view->getContents(), $view->getPathname());
        }
    }
}
