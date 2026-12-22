<?php

namespace Tests\Feature;

use App\Models\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AssetStatusMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_22_000000_convert_asset_status_to_enum_values.php');
    }

    private function assetWithRawStatus(string $status): int
    {
        $id = Asset::factory()->create()->id;
        DB::table('assets')->where('id', $id)->update(['status' => $status]);

        return $id;
    }

    public function test_old_values_are_converted_to_enum_values(): void
    {
        $expected = [
            'Disponível' => 'DISPONIVEL',
            'Em Uso' => 'EM_USO',
            'Manutenção' => 'MANUTENCAO',
            'Em Manutenção' => 'MANUTENCAO',
            'Baixado' => 'BAIXADO',
            'Extraviado' => 'EXTRAVIADO',
            'active' => 'DISPONIVEL',
            'maintenance' => 'MANUTENCAO',
            'archived' => 'BAIXADO',
            'EM_USO' => 'EM_USO',
        ];

        $ids = [];
        foreach (array_keys($expected) as $old) {
            $ids[$old] = $this->assetWithRawStatus($old);
        }

        $deleted = $this->assetWithRawStatus('Em Uso');
        DB::table('assets')->where('id', $deleted)->update(['deleted_at' => now()]);

        $this->migration()->up();

        foreach ($expected as $old => $new) {
            $this->assertDatabaseHas('assets', ['id' => $ids[$old], 'status' => $new]);
        }
        $this->assertDatabaseHas('assets', ['id' => $deleted, 'status' => 'EM_USO']);
    }

    public function test_unknown_value_aborts_instead_of_guessing(): void
    {
        $this->assetWithRawStatus('Emprestado ao vizinho');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Emprestado ao vizinho');

        $this->migration()->up();
    }
}
