<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Enums\ConfigurationSource;
use App\Livewire\Assets;
use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Services\AssetConfigurationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class WriteOffTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->adminUser();
        $this->actingAs($this->admin);
    }

    private function asset(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + [
            'type' => 'COMPUTADOR',
            'status' => AssetStatus::DISPONIVEL,
            'condition' => 'BOM',
            'category_id' => Category::factory(),
        ]);
    }

    private function modified(): Asset
    {
        $asset = $this->asset();
        $service = app(AssetConfigurationService::class);
        $service->record($asset, ConfigurationSource::FABRICA, ['MEMORIA' => '8 GB'], now()->subYear()->toDateString(), $this->admin);
        MaintenanceRecord::factory()->create([
            'asset_id' => $asset->id, 'is_upgrade' => true, 'date' => now(),
            'description' => 'Troca de memória', 'parts_replaced' => 'Fonte 500W',
        ]);
        $service->record($asset, ConfigurationSource::LEVANTAMENTO, ['MEMORIA' => '16 GB'], now()->toDateString(), $this->admin);

        return $asset->fresh();
    }

    private function assertNotWrittenOff(Asset $asset): void
    {
        $this->assertSame(AssetStatus::DISPONIVEL, $asset->fresh()->status);
        $this->assertNull($asset->fresh()->upgrade_parts_checked_at);
    }

    private function assertConfirmationRecorded(Asset $asset): void
    {
        $asset->refresh();
        $this->assertSame(AssetStatus::BAIXADO, $asset->status);
        $this->assertNotNull($asset->upgrade_parts_checked_at);
        $this->assertSame($this->admin->id, $asset->upgrade_parts_checked_by);
    }

    public function test_api_refuses_without_confirmation_and_records_it_when_sent(): void
    {
        Sanctum::actingAs($this->admin);
        $asset = $this->modified();

        foreach ([[], ['upgrade_parts_checked' => false]] as $extra) {
            $this->putJson("/api/assets/{$asset->id}", ['status' => 'BAIXADO'] + $extra)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('upgrade_parts_checked');
        }

        $this->assertNotWrittenOff($asset);

        $this->putJson("/api/assets/{$asset->id}", ['status' => 'BAIXADO', 'upgrade_parts_checked' => true])->assertOk();

        $this->assertConfirmationRecorded($asset);
    }

    public function test_unmodified_asset_is_written_off_without_confirmation(): void
    {
        Sanctum::actingAs($this->admin);
        $asset = $this->asset();

        $this->putJson("/api/assets/{$asset->id}", ['status' => 'BAIXADO'])->assertOk();

        $this->assertNull($asset->fresh()->upgrade_parts_checked_at);
    }

    public function test_screen_lists_the_parts_and_only_writes_off_after_confirmation(): void
    {
        $asset = $this->modified();

        $screen = Livewire::test(Assets\Edit::class, ['asset' => $asset])
            ->assertSee('Memória: 16 GB (de fábrica: 8 GB)')
            ->assertSee('Troca de memória (outras peças: Fonte 500W)')
            ->set('status', 'BAIXADO')
            ->call('save')
            ->assertDispatched('open-confirm-write-off')
            ->assertNoRedirect();

        $this->assertNotWrittenOff($asset);

        $screen->call('confirmWriteOff')->assertHasErrors('upgrade_parts_checked');
        $this->assertNotWrittenOff($asset);

        $screen->set('upgrade_parts_checked', true)->call('confirmWriteOff')->assertHasNoErrors()->assertRedirect();

        $this->assertConfirmationRecorded($asset);
    }

    public function test_open_custody_refuses_before_asking_about_the_parts(): void
    {
        $asset = $this->modified();
        CustodyLog::factory()->create(['checkin_date' => null])->assets()->attach($asset->id);

        Livewire::test(Assets\Edit::class, ['asset' => $asset])
            ->set('status', 'BAIXADO')
            ->call('save')
            ->assertNotDispatched('open-confirm-write-off')
            ->assertHasErrors('status');

        $this->assertNotWrittenOff($asset);
    }
}
