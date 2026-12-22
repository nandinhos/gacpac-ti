<?php

namespace Tests\Feature;

use App\Livewire\Admin\Users\Show as UserShow;
use App\Livewire\Assets\Create;
use App\Livewire\Assets\Edit;
use App\Livewire\Assets\Index;
use App\Models\Asset;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class AssetCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function assetInCategory(array $attributes = []): Asset
    {
        $category = Category::factory()->create(['name' => 'Categoria Visível']);

        return Asset::factory()->create(['category_id' => $category->id] + $attributes);
    }

    public function test_relation_does_not_collide_with_the_column(): void
    {
        $asset = $this->assetInCategory()->fresh();

        $this->assertSame('Categoria Visível', $asset->assetCategory->name);
        $this->assertSame('Categoria Visível', $asset->category_name);
    }

    public function test_pdfs_show_the_category(): void
    {
        $holder = User::factory()->create();
        $asset = $this->assetInCategory(['custodian_user_id' => $holder->id])->load(['assetCategory', 'sector']);
        $data = ['assets' => collect([$asset]), 'title' => 'Teste', 'filters' => [], 'user' => $holder, 'date' => now()];

        foreach (['reports.pdf.assets', 'reports.pdf.term'] as $view) {
            $this->assertStringContainsString('Categoria Visível', view($view, $data)->render(), $view);
        }
    }

    public function test_screens_show_the_category(): void
    {
        $asset = $this->assetInCategory();
        $holder = User::factory()->create(['sector_id' => $asset->sector_id]);
        $this->actingAs($this->adminUser());

        Livewire::test(Index::class)->assertSee('Categoria Visível');
        Livewire::test(UserShow::class, ['user' => $holder])->set('tab', 'assets')->assertSee('Categoria Visível');
    }

    public function test_api_returns_the_category(): void
    {
        Sanctum::actingAs($this->adminUser());
        $asset = $this->assetInCategory();

        $this->getJson("/api/assets/{$asset->id}")
            ->assertOk()
            ->assertJsonPath('data.category.name', 'Categoria Visível');
    }

    public function test_web_create_and_edit_record_category_id_and_the_count_matches(): void
    {
        $this->actingAs($this->adminUser());
        $first = Category::factory()->create(['name' => 'Primeira']);
        $second = Category::factory()->create(['name' => 'Segunda']);

        Livewire::test(Create::class)
            ->set('name', 'Ativo da web')
            ->set('category_id', $first->id)
            ->call('save')
            ->assertHasNoErrors();

        $asset = Asset::where('name', 'Ativo da web')->firstOrFail();
        $this->assertSame([$first->id, 'Primeira'], [$asset->category_id, $asset->category]);
        $this->assertSame(1, $first->assets()->count());

        Livewire::test(Edit::class, ['asset' => $asset])
            ->assertSet('category_id', $first->id)
            ->set('category_id', $second->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$second->id, 'Segunda'], [$asset->fresh()->category_id, $asset->fresh()->category]);
        $this->assertSame(
            ['Primeira' => 0, 'Segunda' => 1],
            Category::withCount('assets')->pluck('assets_count', 'name')->sortKeys()->all(),
        );
    }

    public function test_web_form_requires_an_existing_category(): void
    {
        $this->actingAs($this->adminUser());

        Livewire::test(Create::class)
            ->set('name', 'Sem categoria')
            ->call('save')
            ->assertHasErrors(['category_id' => 'required']);

        $this->assertDatabaseMissing('assets', ['name' => 'Sem categoria']);
    }
}
