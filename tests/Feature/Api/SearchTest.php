<?php

namespace Tests\Feature\Api;

use App\Models\Asset;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_search_ignores_case(): void
    {
        Sanctum::actingAs($this->adminUser());
        $asset = Asset::factory()->create(['name' => 'Notebook Dell']);
        $category = Category::factory()->create(['name' => 'Notebook']);
        $user = User::factory()->create(['name' => 'Operador do Notebook']);
        $byDescription = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'description' => 'Troca de tela do Notebook']);
        $byPerformer = MaintenanceRecord::factory()->create(['asset_id' => $asset->id, 'description' => 'Limpeza', 'performed_by' => 'Oficina Notebook']);

        $expected = [
            '/api/assets' => [$asset->id],
            '/api/categories' => [$category->id],
            '/api/users' => [$user->id],
            "/api/assets/{$asset->id}/maintenance" => [$byDescription->id, $byPerformer->id],
        ];

        foreach ($expected as $uri => $ids) {
            $this->assertEqualsCanonicalizing($ids, $this->getJson("{$uri}?search=notebook")->assertOk()->json('data.*.id'), $uri);
        }
    }
}
