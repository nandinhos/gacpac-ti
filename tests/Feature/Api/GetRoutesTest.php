<?php

namespace Tests\Feature\Api;

use App\Models\Asset;
use App\Models\Category;
use App\Models\CustodyLog;
use App\Models\InventoryRecord;
use App\Models\MaintenanceRecord;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GetRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Rota nova com parâmetro desconhecido quebra o teste até ganhar um valor aqui.
     */
    public function test_no_api_get_route_answers_500_for_the_admin(): void
    {
        Sanctum::actingAs($admin = $this->adminUser());

        $sector = Sector::factory()->create();
        $admin->update(['sector_id' => $sector->id]);
        $category = Category::factory()->create();
        $asset = Asset::factory()->create(['sector_id' => $sector->id, 'category_id' => $category->id]);
        $maintenance = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'next_maintenance_date' => now()->addWeek()]);
        $custody = CustodyLog::factory()->create(['user_id' => $admin->id]);
        $custody->assets()->attach($asset);
        $inventory = InventoryRecord::factory()->create(['sector_id' => $sector->id, 'responsible_user_id' => $admin->id]);

        $parameters = [
            '{asset}' => $asset->id,
            '{qrCode}' => $asset->qr_code,
            '{sector}' => $sector->id,
            '{sectorId}' => $sector->id,
            '{category}' => $category->id,
            '{user}' => $admin->id,
            '{maintenanceRecord}' => $maintenance->id,
            '{custodyLog}' => $custody->id,
            '{inventoryRecord}' => $inventory->id,
        ];

        $uris = collect(Route::getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/') && in_array('GET', $route->methods()))
            ->map(fn ($route) => strtr($route->uri(), $parameters));

        $this->assertGreaterThan(20, $uris->count());

        foreach ($uris as $uri) {
            $this->assertStringNotContainsString('{', $uri);
            $this->getJson("/{$uri}")->assertOk();
        }

        $this->getJson('/api/maintenance/upcoming?days=abc')->assertUnprocessable()->assertJsonValidationErrors('days');
    }
}
