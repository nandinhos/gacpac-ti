<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->index()->constrained()->restrictOnDelete();
            // Excluir usuário não pode apagar a correção nem o autor dela.
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            // {campo: {old, new}}
            $table->json('corrected_fields');
            $table->text('justification');
            $table->string('document_path');
            $table->string('document_name');
            $table->string('document_mime');
            $table->timestamp('created_at');
            $table->boolean('is_demo')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_corrections');
    }
};
