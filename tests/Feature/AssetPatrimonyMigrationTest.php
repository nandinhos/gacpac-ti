<?php

namespace Tests\Feature;

use App\Livewire\Assets\Index;
use App\Models\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AssetPatrimonyMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_patrimony_is_copied_only_when_the_number_is_empty(): void
    {
        $null = Asset::factory()->create(['patrimony_number' => null, 'patrimony_id' => 'LEG-001']);
        $empty = Asset::factory()->create(['patrimony_number' => '', 'patrimony_id' => 'LEG-002']);
        $filled = Asset::factory()->create(['patrimony_number' => 'PAT-003', 'patrimony_id' => 'LEG-003']);
        $deleted = Asset::factory()->create(['patrimony_number' => null, 'patrimony_id' => 'LEG-004']);
        $deleted->delete();
        // O modelo grava vazio como nulo; o dado antigo com texto vazio só existe direto na tabela.
        DB::table('assets')->where('id', $empty->id)->update(['patrimony_number' => '']);

        (require database_path('migrations/2026_12_22_400000_copy_patrimony_id_to_patrimony_number.php'))->up();

        $this->assertSame('LEG-001', $null->fresh()->patrimony_number);
        $this->assertSame('LEG-002', $empty->fresh()->patrimony_number);
        $this->assertSame('PAT-003', $filled->fresh()->patrimony_number);
        $this->assertSame('LEG-004', Asset::withTrashed()->find($deleted->id)->patrimony_number);

        $this->actingAs($this->adminUser());
        Livewire::test(Index::class)->assertSee('LEG-001')->assertSee('LEG-002')->assertSee('PAT-003');
    }
}
