<?php

namespace Tests\Feature;

use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\Users\Index as UsersIndex;
use App\Livewire\Assets\Index as AssetsIndex;
use App\Livewire\Categories\Index as CategoriesIndex;
use App\Livewire\Custody\Index as CustodyIndex;
use App\Livewire\Maintenance\Index as MaintenanceIndex;
use App\Livewire\Sectors\Index as SectorsIndex;
use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->adminUser());
    }

    /**
     * Percorre as páginas e confere que cada id aparece uma única vez.
     */
    private function assertPagesCoverExactly(Testable $list, string $key, Collection $expected): void
    {
        $seen = collect();

        for ($page = 1; $page <= (int) ceil($expected->count() / 15); $page++) {
            $items = $list->call('gotoPage', $page)->viewData($key);
            $this->assertSame(15, $items->perPage());
            $seen = $seen->merge($items->pluck('id'));
        }

        $this->assertCount($expected->count(), $seen);
        $this->assertEqualsCanonicalizing($expected->all(), $seen->all());
    }

    public static function assetSorts(): array
    {
        return [[''], ['name'], ['patrimony_number'], ['type'], ['sector_id'], ['status']];
    }

    #[Test]
    #[DataProvider('assetSorts')]
    public function assets_pages_neither_repeat_nor_skip_items(string $sort): void
    {
        // Valores empatados em tudo que se ordena: só o desempate por id separa as páginas
        $sector = Sector::factory()->create();
        Asset::factory()->count(32)->create(['name' => 'Igual', 'type' => 'MONITOR', 'status' => 'DISPONIVEL', 'sector_id' => $sector->id, 'created_at' => now()]);

        $this->assertPagesCoverExactly(Livewire::test(AssetsIndex::class)->set('sortField', $sort), 'assets', Asset::pluck('id'));
    }

    #[Test]
    public function categories_sort_and_paginate_without_repeating(): void
    {
        foreach (range(1, 32) as $i) {
            Category::create(['name' => sprintf('Categoria %02d', $i)]);
        }
        Asset::factory()->create(['category_id' => Category::where('name', 'Categoria 20')->value('id')]);

        $list = Livewire::test(CategoriesIndex::class);
        $this->assertSame('Categoria 01', $list->viewData('categories')->first()->name);
        $this->assertPagesCoverExactly($list, 'categories', Category::pluck('id'));

        $list->call('gotoPage', 1)->call('sortBy', 'assets_count')->call('sortBy', 'assets_count');
        $this->assertSame('Categoria 20', $list->viewData('categories')->first()->name);
        $this->assertPagesCoverExactly($list, 'categories', Category::pluck('id'));
    }

    #[Test]
    public function sectors_sort_and_paginate_without_repeating(): void
    {
        foreach (range(32, 1) as $i) {
            Sector::create(['name' => sprintf('Setor %02d', $i), 'is_active' => true]);
        }
        User::factory()->create(['sector_id' => Sector::where('name', 'Setor 20')->value('id')]);

        $list = Livewire::test(SectorsIndex::class);
        $this->assertSame('Setor 01', $list->viewData('sectors')->first()->name);
        $this->assertPagesCoverExactly($list, 'sectors', Sector::pluck('id'));

        $list->call('gotoPage', 1)->call('sortBy', 'users_count')->call('sortBy', 'users_count');
        $this->assertSame('Setor 20', $list->viewData('sectors')->first()->name);

        $this->assertPagesCoverExactly($list->call('sortBy', 'is_active'), 'sectors', Sector::pluck('id'));
    }

    #[Test]
    public function maintenance_pages_neither_repeat_nor_skip_and_keep_the_total_cost(): void
    {
        $asset = Asset::factory()->create();
        MaintenanceRecord::factory()->count(32)->create(['asset_id' => $asset->id, 'date' => '2026-01-10', 'cost' => 10]);

        $list = Livewire::test(MaintenanceIndex::class, ['asset' => $asset]);
        $this->assertPagesCoverExactly($list, 'records', MaintenanceRecord::pluck('id'));

        foreach ([1, 2, 3] as $page) {
            $list->call('gotoPage', $page);
            $this->assertEquals(320, $list->viewData('totalCost'), "Página {$page}");
            $list->assertSee('R$ 320,00');
        }
    }

    #[Test]
    public function sector_staff_row_is_joined_to_its_card_on_mobile(): void
    {
        $sector = Sector::factory()->create();

        Livewire::test(SectorsIndex::class)
            ->assertSeeHtml('x-bind:aria-expanded="activeSector === '.$sector->id.'"')
            ->assertSeeHtmlInOrder(['data-expand', 'x-show="activeSector === '.$sector->id.'"', 'Efetivo do Setor']);

        $css = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString('tr[data-expand]', $css);
        $this->assertStringContainsString('tr[aria-expanded="true"]', $css);
    }

    #[Test]
    public function asset_search_ignores_case(): void
    {
        $dell = Asset::factory()->create(['name' => 'Notebook Dell']);
        Asset::factory()->create(['name' => 'Impressora HP', 'brand' => 'HP']);

        $found = Livewire::test(AssetsIndex::class)->set('search', 'dELL')->viewData('assets');

        $this->assertSame([$dell->id], $found->pluck('id')->all());
    }

    #[Test]
    public function custody_search_ignores_case(): void
    {
        $silva = CustodyLog::factory()->create(['user_id' => User::factory()->create(['name' => 'Silva'])->id]);
        CustodyLog::factory()->create(['user_id' => User::factory()->create(['name' => 'Souza'])->id]);

        $found = Livewire::test(CustodyIndex::class)->set('search', 'sILVA')->viewData('custodyLogs');

        $this->assertSame([$silva->id], $found->pluck('id')->all());
    }

    #[Test]
    public function user_search_ignores_case(): void
    {
        $silva = User::factory()->create(['name' => 'Beltrano Silva']);

        $found = Livewire::test(UsersIndex::class)->set('search', 'bELTRANO')->viewData('users');

        $this->assertSame([$silva->id], $found->pluck('id')->all());
    }

    #[Test]
    public function no_screen_searches_with_case_sensitive_like(): void
    {
        foreach (File::allFiles(app_path('Livewire')) as $file) {
            $this->assertDoesNotMatchRegularExpression("/'like'/i", $file->getContents(), $file->getPathname());
        }

        // A busca nos valores da auditoria é sobre coluna JSON
        Asset::factory()->create(['name' => 'Roteador Cisco']);
        Livewire::test(AuditLogs::class)->set('search', 'rOTEADOR')->assertSee('Roteador Cisco');
    }
}
