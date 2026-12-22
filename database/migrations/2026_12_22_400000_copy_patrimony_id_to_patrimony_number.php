<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * As telas leem `patrimony_number`; registros antigos só têm o legado `patrimony_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('assets')
            ->where(fn ($query) => $query->whereNull('patrimony_number')->orWhere('patrimony_number', ''))
            ->whereNotNull('patrimony_id')
            ->where('patrimony_id', '!=', '')
            ->update(['patrimony_number' => DB::raw('patrimony_id')]);
    }

    public function down(): void
    {
        // Não há como distinguir o valor copiado de um digitado igual; nada a desfazer.
    }
};
