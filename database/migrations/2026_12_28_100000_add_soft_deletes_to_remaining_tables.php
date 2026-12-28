<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nada mais é apagado de verdade pelas telas ou pela API.
 */
return new class extends Migration
{
    private const TABLES = [
        'custody_logs', 'inventory_records', 'inventory_assets', 'uncatalogued_items',
        'maintenance_records', 'asset_photos', 'notifications',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->softDeletes());
        }
    }

    /** Sem a coluna, o que foi excluído voltaria a aparecer como ativo: por isso não desfaz com exclusões gravadas. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (DB::table($name)->whereNotNull('deleted_at')->exists()) {
                throw new RuntimeException("{$name} tem registros excluídos: desfazer a migration os traria de volta.");
            }
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
        }
    }
};
