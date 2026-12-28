<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sequência do código interno (`TI-000001`). Só acrescenta: nenhum código gravado muda.
 * A sequência não volta atrás, então o número de um ativo excluído não é reutilizado.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pertence à coluna: assim some junto com a tabela num banco descartável.
        DB::statement('CREATE SEQUENCE asset_code_seq OWNED BY assets.qr_code');
    }

    public function down(): void
    {
        DB::statement('DROP SEQUENCE IF EXISTS asset_code_seq');
    }
};
