<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma linha por devolução. payload guarda o texto exato que foi selado.
        Schema::create('custody_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_log_id')->index()->constrained('custody_logs')->cascadeOnDelete();
            $table->text('payload');
            $table->char('seal', 64);
            $table->char('key_id', 8);
            $table->timestamp('created_at')->nullable();
        });

        // Nulo: devolução anterior ao selo.
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->foreignId('custody_return_id')->nullable()->index()->constrained('custody_returns')->noActionOnDelete();
        });

        // Termos e comprovantes assinados em papel. Remover só marca: o arquivo continua guardado.
        Schema::create('custody_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custody_log_id')->index()->constrained('custody_logs')->cascadeOnDelete();
            // Nulo no termo da cautela; preenchido no comprovante de devolução.
            $table->foreignId('custody_return_id')->nullable()->index()->constrained('custody_returns')->cascadeOnDelete();
            $table->string('path');
            // Nulo só no termo enviado antes desta tabela existir.
            $table->char('sha256', 64)->nullable();
            $table->json('asset_ids')->nullable();
            $table->text('justification')->nullable();
            $table->foreignId('uploaded_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('removal_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custody_documents');
        Schema::table('custody_assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('custody_return_id'));
        Schema::dropIfExists('custody_returns');
    }
};
