<?php

namespace Tests\Feature;

use App\Enums\ConfigurationSource;
use App\Livewire\Assets;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Services\AssetConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ModifiedAssetsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->adminUser();
        $this->actingAs($this->admin);
    }

    private function computer(string $name): Asset
    {
        return Asset::factory()->create(['type' => 'COMPUTADOR', 'name' => $name]);
    }

    private function upgraded(string $name, array $costs): Asset
    {
        $asset = $this->computer($name);

        foreach ($costs as $cost) {
            MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true, 'cost' => $cost]);
        }

        app(AssetConfigurationService::class)->refreshModified($asset);

        return $asset;
    }

    private function surveyed(string $name): Asset
    {
        $asset = $this->computer($name);
        $service = app(AssetConfigurationService::class);
        $service->record($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], now()->subYear()->toDateString(), $this->admin);
        $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '16 GB'], now()->toDateString(), $this->admin);

        return $asset;
    }

    public function test_filter_keeps_upgraded_and_surveyed_assets_only(): void
    {
        $this->upgraded('Com upgrade', [100]);
        $this->surveyed('Com levantamento');
        $this->computer('Sem mudança');

        Livewire::test(Assets\Index::class)
            ->assertSee('Sem mudança')
            ->set('modified', '1')
            ->assertSee('Com upgrade')
            ->assertSee('Com levantamento')
            ->assertDontSee('Sem mudança');
    }

    public function test_upgrade_cost_sums_only_valid_upgrades(): void
    {
        $asset = $this->upgraded('Com upgrade', [100.50, 200]);
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => false, 'cost' => 999]);
        MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'is_upgrade' => true, 'cost' => 777])
            ->annul($this->admin, 'engano');

        Livewire::test(Assets\Index::class)->assertSee('Custo de upgrades: R$ 300,50');
    }

    public function test_cost_does_not_query_once_per_row(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::test(Assets\Index::class);
            DB::disableQueryLog();

            return collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'maintenance_records'))->count();
        };

        $this->upgraded('Um', [10]);
        $one = $count();
        $this->upgraded('Dois', [20]);
        $this->upgraded('Três', [30]);

        $this->assertSame(1, $one);
        $this->assertSame(1, $count());
    }

    public function test_unknown_filter_value_is_ignored(): void
    {
        $this->computer('Sem mudança');

        Livewire::withQueryParams(['modified' => 'abc'])->test(Assets\Index::class)
            ->assertOk()
            ->assertSee('Sem mudança');
    }
}
