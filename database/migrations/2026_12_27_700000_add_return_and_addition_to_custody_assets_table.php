<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tudo nulo: em cautela antiga já baixada, a devolução continua sendo a data da baixa.
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->timestamp('returned_at')->nullable();
            // Excluir usuário não pode apagar quem recebeu ou incluiu o item.
            $table->foreignId('returned_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('return_reason')->nullable();
            // Só no item incluído depois da emissão.
            $table->foreignId('added_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('add_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('returned_by');
            $table->dropConstrainedForeignId('added_by');
            $table->dropColumn(['returned_at', 'return_reason', 'add_reason']);
        });
    }
};
