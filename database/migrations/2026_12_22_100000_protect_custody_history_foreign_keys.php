<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Excluir usuário não pode apagar histórico de cautela nem de comissão.
     */
    public function up(): void
    {
        Schema::table('custody_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('inventory_commission_members', function (Blueprint $table) {
            $table->dropForeign(['military_user_id']);
            $table->foreign('military_user_id')->references('id')->on('users')->restrictOnDelete();
        });

        // A chave já é "set null"; faltava a coluna aceitar nulo
        Schema::table('reopen_history', function (Blueprint $table) {
            $table->unsignedBigInteger('reopened_by_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('custody_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::table('inventory_commission_members', function (Blueprint $table) {
            $table->dropForeign(['military_user_id']);
            $table->foreign('military_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
