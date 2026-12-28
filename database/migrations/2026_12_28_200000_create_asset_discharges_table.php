<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_discharges', function (Blueprint $table) {
            $table->id();
            // Descarrega-se uma vez só, e a prova não some com o ativo nem com o autor.
            $table->foreignId('asset_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->string('reason');
            $table->text('justification');
            $table->string('document_path');
            $table->string('document_name');
            $table->string('document_mime');
            $table->string('sha256', 64);
            $table->timestamp('created_at');
            $table->boolean('is_demo')->default(false)->index();
        });
    }

    public function down(): void
    {
        // Desfazer apagaria a prova de por que o ativo saiu da carga.
        if (DB::table('asset_discharges')->exists()) {
            throw new RuntimeException('Há descargas registradas: desfazer esta migration apagaria a prova delas.');
        }

        Schema::dropIfExists('asset_discharges');
    }
};
