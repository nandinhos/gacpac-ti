<?php

namespace Tests\Feature;

use App\Livewire\Assets\Create;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AssetCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A sequência não volta com o rollback do teste. `setval`, e não `ALTER`, que travaria a outra conexão.
        DB::select("select setval('asset_code_seq', 1, false)");
    }

    private function newAsset(array $attributes = []): Asset
    {
        return Asset::factory()->create($attributes + ['qr_code' => null]);
    }

    public function test_screen_and_api_share_one_sequence(): void
    {
        $admin = $this->adminUser();
        $category = Category::factory()->create();
        $sector = Sector::factory()->create();

        Livewire::actingAs($admin)->test(Create::class)
            ->assertSet('qr_code', '')
            ->set('name', 'Pela tela')
            ->set('category_id', $category->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->actingAs($admin, 'sanctum')->postJson('/api/assets', [
            'name' => 'Pela API', 'status' => 'DISPONIVEL', 'category_id' => $category->id, 'sector_id' => $sector->id,
        ])->assertCreated()->assertJsonPath('data.qr_code', 'TI-000002');

        $this->assertSame('TI-000001', Asset::where('name', 'Pela tela')->value('qr_code'));
    }

    public function test_informed_code_is_kept_and_later_skipped(): void
    {
        $this->assertSame('TI-000002', $this->newAsset(['qr_code' => 'TI-000002'])->qr_code);

        $this->assertSame('TI-000001', $this->newAsset()->qr_code);
        $this->assertSame('TI-000003', $this->newAsset()->qr_code);
    }

    public function test_simultaneous_registrations_get_different_numbers(): void
    {
        // Outra conexão, como outro pedido: o primeiro cadastro ainda não foi confirmado (commit).
        config(['database.connections.segunda' => config('database.connections.pgsql')]);

        try {
            $first = $this->newAsset()->qr_code;
            $second = DB::connection('segunda')->scalar("select nextval('asset_code_seq')");

            $this->assertSame('TI-000001', $first);
            $this->assertSame(2, (int) $second);
            $this->assertSame('TI-000003', $this->newAsset()->qr_code);
        } finally {
            DB::purge('segunda');
        }
    }

    public function test_number_of_a_deleted_asset_is_never_reused(): void
    {
        $this->newAsset()->delete();
        $this->newAsset()->forceDelete();

        $this->assertSame('TI-000003', $this->newAsset()->qr_code);
    }

    public function test_registration_undone_does_not_return_its_number(): void
    {
        DB::beginTransaction();
        $this->newAsset();
        DB::rollBack();

        $this->assertSame('TI-000002', $this->newAsset()->qr_code);
    }

    public function test_migration_keeps_existing_codes(): void
    {
        $old = Asset::factory()->create(['qr_code' => 'ASSET-000123']);
        $migration = require database_path('migrations/2026_12_29_000000_create_asset_code_sequence.php');

        $migration->down();
        $migration->up();
        $old->update(['notes' => 'Editado depois']);

        $this->assertSame('ASSET-000123', $old->fresh()->qr_code);
    }
}
