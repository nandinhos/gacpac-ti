<?php

namespace Tests\Feature;

use App\Livewire\Assets\Edit;
use App\Livewire\Assets\Index;
use App\Models\Asset;
use App\Models\User;
use App\Services\AssetLabelService;
use App\Services\AssetService;
use App\Services\AssetSheetService;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AssetLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_label_carries_the_patrimony_number_or_the_internal_code(): void
    {
        $this->assertSame('123456', Asset::factory()->create(['patrimony_number' => '123456'])->labelCode());
        $this->assertSame('TI-SEM', Asset::factory()->create(['qr_code' => 'TI-SEM', 'patrimony_number' => null])->labelCode());
    }

    public function test_patrimony_number_received_later_changes_the_label_and_keeps_the_old_code_working(): void
    {
        $asset = Asset::factory()->create(['qr_code' => 'TI-ANTIGA', 'patrimony_number' => null]);

        app(AssetService::class)->update($asset, ['patrimony_number' => '654321']);

        $this->assertSame('654321', $asset->fresh()->labelCode());
        $this->assertTrue(app(AssetService::class)->findByQrCode('TI-ANTIGA')->is($asset));
        $this->actingAs($this->adminUser(), 'sanctum')->getJson('/api/assets/qr/TI-ANTIGA')
            ->assertOk()->assertJsonPath('data.id', $asset->id);
    }

    private function viewer(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('assets.view', 'web'));

        return $user;
    }

    private function pages(DomPdf $pdf): int
    {
        $pdf->output();

        return $pdf->getDomPDF()->getCanvas()->get_page_count();
    }

    public function test_labels_require_assets_view(): void
    {
        $asset = Asset::factory()->create();
        $outsider = User::factory()->create();

        foreach ([route('assets.label', $asset), route('assets.labels', ['ids' => $asset->id])] as $url) {
            $this->get($url)->assertRedirect(route('login'));
            $this->actingAs($outsider)->get($url)->assertForbidden();
            $this->actingAs($this->viewer())->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
            auth()->logout();
        }
    }

    public function test_generation_is_local(): void
    {
        Http::preventStrayRequests();

        $qr = app(AssetLabelService::class)->qr(Asset::factory()->create());

        $this->assertStringStartsWith('data:image/png;base64,', $qr);
    }

    public function test_asset_screen_and_sheet_show_the_qr_and_the_readable_number(): void
    {
        $asset = Asset::factory()->create(['patrimony_number' => '778899', 'type' => 'COMPUTADOR']);
        $qr = app(AssetLabelService::class)->qr($asset);

        Livewire::actingAs($this->viewer())->test(Edit::class, ['asset' => $asset])
            ->assertSee($qr, false)->assertSee('778899')->assertSee('Imprimir etiqueta')
            ->assertSee(route('assets.label', $asset), false);

        $sheet = view('reports.pdf.asset-sheet', app(AssetSheetService::class)->data($asset) + ['title' => 'Ficha'])->render();
        $this->assertStringContainsString($qr, $sheet);
    }

    public function test_sheet_of_labels_follows_the_configured_quantity_even_with_long_descriptions(): void
    {
        $labels = app(AssetLabelService::class);
        $perPage = config('labels.columns') * config('labels.rows');
        $assets = Asset::factory()->count($perPage)->create(['name' => str_repeat('Descrição muito longa ', 11).str_repeat('X', 12)]);

        $this->assertSame(1, $this->pages($labels->pdf($assets)));
        $this->assertSame(2, $this->pages($labels->pdf($assets->concat([Asset::factory()->create()]))));

        config(['labels.rows' => 2, 'labels.columns' => 2]);
        $this->assertSame(2, $this->pages($labels->pdf($assets->take(5))));

        $html = view('reports.pdf.asset-labels', [
            'pages' => [[['asset' => $assets[0], 'code' => 'TI-1', 'qr' => '']]], 'columns' => 3, 'width' => 63.33, 'height' => 39.43,
        ])->render();
        $this->assertStringNotContainsString($assets[0]->name, $html);
        $this->assertStringContainsString('overflow: hidden', $html);
    }

    public function test_up_to_the_limit_is_printed_and_above_it_is_refused(): void
    {
        $ids = Asset::factory()->count(101)->create()->pluck('id');
        $this->actingAs($this->viewer());

        $this->get(route('assets.labels', ['ids' => $ids->take(100)->implode(',')]))->assertOk();
        $this->get(route('assets.labels', ['ids' => $ids->implode(',')]))
            ->assertRedirect(route('assets.index'))->assertSessionHasErrors('ids');
    }

    public function test_invalid_selection_returns_to_the_list(): void
    {
        $this->actingAs($this->viewer());

        foreach (['', '?ids=', '?ids=abc', '?ids[]=1', '?ids=1,,2', '?ids=999999', '?ids=99999999999999999999'] as $query) {
            $this->get('/assets/labels'.$query)->assertRedirect(route('assets.index'))->assertSessionHasErrors('ids');
        }
    }

    public function test_list_selects_assets_for_printing(): void
    {
        [$first, $second] = Asset::factory()->count(2)->create();

        Livewire::actingAs($this->viewer())->test(Index::class)
            ->assertDontSee('Imprimir etiquetas')
            ->set('selected', [(string) $first->id])
            ->assertSee(route('assets.labels', ['ids' => $first->id]), false)
            ->call('selectPage', [$first->id, $second->id, 'x', ['y']])
            ->assertSet('selected', [(string) $first->id, (string) $second->id])
            ->call('clearSelection')
            ->assertSet('selected', [])
            ->set('selected', array_map(strval(...), range(1, 101)))
            ->assertSee('Imprima no máximo 100 etiquetas por vez.')
            ->assertDontSee('Imprimir etiquetas');
    }
}
