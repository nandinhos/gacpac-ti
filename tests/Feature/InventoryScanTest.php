<?php

namespace Tests\Feature;

use App\Livewire\Inventory\Show;
use App\Models\Asset;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InventoryScanTest extends TestCase
{
    use RefreshDatabase;

    private InventoryRecord $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->adminUser());
        $this->inventory = InventoryRecord::factory()->create(['sector_id' => null]);
    }

    private function screen(): Testable
    {
        return Livewire::test(Show::class, ['inventory' => $this->inventory]);
    }

    private function asset(array $data = []): Asset
    {
        return Asset::factory()->create($data + [
            'name' => 'Monitor LG UltraGear 27',
            'qr_code' => 'EXEMPLO-0004',
            'patrimony_number' => '778899',
            'serial_number' => 'SN-4455',
        ]);
    }

    public static function codes(): array
    {
        return ['BMP' => ['778899'], 'código interno' => ['EXEMPLO-0004'], 'número de série' => ['SN-4455'], 'com espaços' => [' 778899 ']];
    }

    #[DataProvider('codes')]
    public function test_screen_and_api_find_the_asset_by_any_of_its_codes(string $code): void
    {
        $asset = $this->asset();

        $this->screen()
            ->call('findAsset', $code)
            ->assertHasNoErrors()
            ->assertSet('qrCodeInput', '')
            ->assertSet('scanNotice.type', 'success')
            ->assertSee('Conferido: Monitor LG UltraGear 27 (EXEMPLO-0004)')
            ->assertDispatched('asset-found');

        $this->assertSame([$asset->id], InventoryAsset::pluck('asset_id')->all());

        Sanctum::actingAs($this->adminUser(), ['*']);
        $this->getJson('/api/assets/qr/'.rawurlencode($code))->assertOk()->assertJsonPath('data.id', $asset->id);
    }

    public function test_code_shared_by_two_assets_registers_none(): void
    {
        $this->asset();
        Asset::factory()->create(['name' => 'Outro', 'qr_code' => 'QR-OUTRO', 'serial_number' => '778899']);

        $this->screen()
            ->set('qrCodeInput', '778899')
            ->call('findAsset')
            ->assertHasErrors('qrCodeInput')
            ->assertSet('scanNotice.type', 'error')
            ->assertSee('serve a mais de um ativo')
            ->assertNotDispatched('asset-found');

        $this->assertSame(0, InventoryAsset::count());

        Sanctum::actingAs($this->adminUser(), ['*']);
        $this->getJson('/api/assets/qr/778899')->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_same_label_read_twice_registers_once_and_warns(): void
    {
        $asset = $this->asset();

        $this->screen()
            ->call('findAsset', '778899')
            ->assertSet('scanNotice.number', 1)
            ->call('findAsset', '778899')
            ->assertSet('scanNotice.type', 'warning')
            ->assertSet('scanNotice.number', 2)
            ->assertSee('já foi registrado neste inventário: Monitor LG UltraGear 27')
            ->assertDontSee('Conferido: Monitor')
            ->assertNotDispatched('asset-found');

        $this->assertSame(1, InventoryAsset::where('asset_id', $asset->id)->count());
    }

    public function test_unknown_or_invalid_reading_warns_without_server_error(): void
    {
        $screen = $this->screen()
            ->call('findAsset', 'NADA')
            ->assertHasErrors('qrCodeInput')
            ->assertSet('scanNotice.type', 'error')
            ->assertSee('Ativo não encontrado: NADA.');

        foreach (["a\0b", str_repeat('x', 300), ['lista'], ''] as $invalid) {
            $screen->call('findAsset', $invalid)->assertOk();
        }

        $this->assertSame(0, InventoryAsset::count());

        Sanctum::actingAs($this->adminUser(), ['*']);
        $this->getJson('/api/assets/qr/NADA')->assertNotFound();
        $this->getJson('/api/assets/qr/%00')->assertNotFound();
    }

    public function test_reader_offers_system_buttons_in_portuguese(): void
    {
        $this->screen()
            ->assertSee(['Permitir câmera', 'Ler de uma imagem', 'Fechar'])
            ->assertDontSee('Request Camera Permissions');
    }
}
