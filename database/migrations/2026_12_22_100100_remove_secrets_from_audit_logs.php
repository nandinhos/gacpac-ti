<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Apaga senha e token gravados na auditoria antes de o trait ignorar atributos ocultos.
     */
    public function up(): void
    {
        foreach (['old_values', 'new_values'] as $column) {
            DB::update(
                "update audit_logs set {$column} = ({$column}::jsonb - 'password' - 'remember_token')::text where {$column} like '{%'"
            );
        }
    }

    public function down(): void
    {
        // Sem volta: os valores removidos eram segredos
    }
};
