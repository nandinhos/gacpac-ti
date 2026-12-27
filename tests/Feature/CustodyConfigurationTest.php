<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Services\AssetConfigurationService;
use App\Services\CustodyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustodyConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private const HEADING = 'Configuração na entrega:';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->adminUser();
        $this->actingAs($this->admin);
    }

    private function computer(array $configuration = [], array $attributes = []): Asset
    {
        $asset = Asset::factory()->create($attributes + ['type' => 'COMPUTADOR', 'status' => AssetStatus::DISPONIVEL]);

        if ($configuration) {
            app(AssetConfigurationService::class)->record($asset, ConfigurationSource::FABRICA, $configuration, now()->subYear()->toDateString(), $this->admin);
        }

        return $asset;
    }

    private function open(Asset ...$assets): CustodyLog
    {
        return app(CustodyService::class)->create(
            ['user_id' => User::factory()->create()->id, 'checkout_date' => now()->toDateString()],
            array_map(fn (Asset $asset) => $asset->id, $assets),
        );
    }

    private function stored(CustodyLog $custody, Asset $asset): ?array
    {
        $value = DB::table('custody_assets')
            ->where(['custody_log_id' => $custody->id, 'asset_id' => $asset->id])
            ->value('configuration');

        return $value === null ? null : json_decode($value, true);
    }

    private function upgradeMemory(Asset $asset, string $memory): void
    {
        $record = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true]);

        app(AssetConfigurationService::class)->record($asset, ConfigurationSource::UPGRADE, ['MEMORIA' => $memory], now()->toDateString(), $this->admin, $record->id);
    }

    public function test_creation_and_added_asset_keep_the_configuration_in_force(): void
    {
        $first = $this->computer(['MEMORIA' => '8 GB DDR4', 'PROCESSADOR' => 'Core i5']);
        app(AssetConfigurationService::class)->record($first, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '16 GB DDR4'], now()->toDateString(), $this->admin);
        $second = $this->computer(['ARMAZENAMENTO' => 'SSD 480 GB']);

        $custody = $this->open($first);
        app(CustodyService::class)->addAsset($custody, $second->id, 'Faltou na emissão');

        $this->assertEquals(['PROCESSADOR' => 'Core i5', 'MEMORIA' => '16 GB DDR4'], $this->stored($custody, $first));
        $this->assertEquals(['ARMAZENAMENTO' => 'SSD 480 GB'], $this->stored($custody, $second));
    }

    public function test_asset_without_configuration_stores_nothing(): void
    {
        $empty = $this->computer();
        $monitor = Asset::factory()->create(['type' => 'MONITOR', 'status' => AssetStatus::DISPONIVEL]);

        $custody = $this->open($empty, $monitor);

        $this->assertNull($this->stored($custody, $empty));
        $this->assertNull($this->stored($custody, $monitor));
    }

    public function test_term_shows_bmp_name_and_configuration_and_a_later_upgrade_does_not_change_it(): void
    {
        $asset = $this->computer(['MEMORIA' => '8 GB DDR4'], ['patrimony_number' => '998877', 'name' => 'Desktop do termo']);
        $custody = $this->open($asset);

        $this->get(route('custody.print', $custody))->assertOk()
            ->assertSeeInOrder(['BMP 998877', 'Desktop do termo', self::HEADING, 'Memória: 8 GB DDR4'], false);

        app(CustodyService::class)->checkin($custody);
        $this->upgradeMemory($asset, '32 GB DDR4');

        $this->get(route('custody.print', $custody))->assertOk()
            ->assertSee('Memória: 8 GB DDR4')
            ->assertDontSee('32 GB DDR4');

        // A cautela nova leva a configuração nova.
        $this->get(route('custody.print', $this->open($asset->fresh())))->assertSee('Memória: 32 GB DDR4');
    }

    public function test_old_custody_without_stored_configuration_prints_without_it(): void
    {
        $asset = $this->computer(['MEMORIA' => '8 GB DDR4']);
        $custody = CustodyLog::factory()->create();
        $custody->assets()->attach($asset->id);

        $this->get(route('custody.print', $custody))->assertOk()
            ->assertSee($asset->name)
            ->assertSee($asset->qr_code)
            ->assertDontSee(self::HEADING)
            ->assertDontSee('8 GB DDR4');
    }
}
