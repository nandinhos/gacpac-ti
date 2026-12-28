<?php

namespace Tests\Unit\Controllers;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AssetControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Create and authenticate a user
        $role = Role::firstOrCreate(['name' => 'admin']);
        $permissions = ['assets.view', 'assets.create', 'assets.edit', 'assets.delete'];
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $role->syncPermissions($permissions);

        $user = User::factory()->create([
            'is_active' => true,
        ]);
        $user->assignRole($role);

        Sanctum::actingAs($user);
    }

    public function test_index_returns_paginated_assets()
    {
        $category = Category::factory()->create();
        $sector = Sector::factory()->create();
        Asset::factory()->count(15)->create(['sector_id' => $sector->id, 'category_id' => $category->id]);

        $response = $this->getJson('/api/assets');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'qr_code',
                        'status',
                        'category_id',
                        'sector_id',
                    ],
                ],
            ]);
    }

    public function test_store_creates_new_asset()
    {
        $category = Category::factory()->create();
        $sector = Sector::factory()->create();

        $assetData = [
            'name' => 'Notebook Dell',
            'model' => 'Inspiron 15',
            'brand' => 'Dell',
            'qr_code' => 'QR001',
            'serial_number' => 'DL123456789',
            'category_id' => $category->id,
            'sector_id' => $sector->id,
            'status' => 'DISPONIVEL',
        ];

        $response = $this->postJson('/api/assets', $assetData);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Notebook Dell');

        $this->assertDatabaseHas('assets', [
            'name' => 'Notebook Dell',
            'serial_number' => 'DL123456789',
        ]);
    }

    public function test_show_returns_asset_with_relationships()
    {
        $category = Category::factory()->create();
        $sector = Sector::factory()->create();
        $asset = Asset::factory()->create(['sector_id' => $sector->id, 'category_id' => $category->id]);

        $response = $this->getJson("/api/assets/{$asset->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'name',
                    'qr_code',
                    'category',
                    'sector',
                ],
            ]);
    }

    public function test_update_modifies_existing_asset()
    {
        $category = Category::factory()->create();
        $sector = Sector::factory()->create();
        $asset = Asset::factory()->create(['sector_id' => $sector->id, 'category_id' => $category->id]);

        $newSector = Sector::factory()->create();
        $updateData = [
            'sector_id' => $newSector->id,
            'status' => 'MANUTENCAO',
        ];

        $response = $this->putJson("/api/assets/{$asset->id}", $updateData);

        $response->assertStatus(200)
            ->assertJsonPath('data.sector_id', $newSector->id);

        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'sector_id' => $newSector->id,
            'status' => 'MANUTENCAO',
        ]);
    }

    public function test_get_by_qr_code_returns_asset()
    {
        $category = Category::factory()->create();
        $sector = Sector::factory()->create();
        $asset = Asset::factory()->create([
            'sector_id' => $sector->id,
            'category_id' => $category->id,
            'qr_code' => 'QR123',
        ]);

        $response = $this->getJson('/api/assets/qr/QR123');

        $response->assertStatus(200)
            ->assertJsonPath('data.qr_code', 'QR123');
    }

    public function test_new_asset_without_code_gets_incremental_code()
    {
        $body = [
            'name' => 'Sem código', 'status' => 'DISPONIVEL',
            'category_id' => Category::factory()->create()->id,
            'sector_id' => Sector::factory()->create()->id,
        ];

        $first = $this->postJson('/api/assets', $body)->assertCreated()->json('data.qr_code');
        $second = $this->postJson('/api/assets', $body)->assertCreated()->json('data.qr_code');

        $this->assertMatchesRegularExpression('/^TI-\d{6}$/', $first);
        $this->assertSame((int) substr($first, 3) + 1, (int) substr($second, 3));
        // A sugestão de código saiu: o número só nasce ao salvar.
        $this->getJson('/api/assets/utils/next-qr-code')->assertNotFound();
    }
}
