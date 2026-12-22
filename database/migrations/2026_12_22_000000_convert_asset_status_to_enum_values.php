<?php

use App\Enums\AssetStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Grafias antigas que não se resolvem só tirando acentos e espaços.
     */
    private const ALIASES = [
        'EM_MANUTENCAO' => AssetStatus::MANUTENCAO,
        'ACTIVE' => AssetStatus::DISPONIVEL,
        'MAINTENANCE' => AssetStatus::MANUTENCAO,
        'ARCHIVED' => AssetStatus::BAIXADO,
    ];

    public function up(): void
    {
        // DB::table alcança também os ativos excluídos (soft delete).
        foreach (DB::table('assets')->distinct()->pluck('status') as $old) {
            // "Em Uso" -> EM_USO, "Manutenção" -> MANUTENCAO
            $key = strtoupper(Str::slug($old, '_'));
            $new = AssetStatus::tryFrom($key) ?? self::ALIASES[$key]
                ?? throw new RuntimeException("Status de ativo desconhecido: [{$old}]. Corrija o registro e rode a migration de novo.");

            if ($new->value !== $old) {
                DB::table('assets')->where('status', $old)->update(['status' => $new->value]);
            }
        }
    }

    public function down(): void
    {
        // Sem volta: as grafias antigas eram várias para o mesmo status.
    }
};
