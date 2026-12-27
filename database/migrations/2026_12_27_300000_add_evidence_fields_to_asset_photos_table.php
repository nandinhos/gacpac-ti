<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tudo nulo: a foto que já existe continua valendo como foto comum.
        Schema::table('asset_photos', function (Blueprint $table) {
            $table->foreignId('maintenance_record_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('asset_configuration_change_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('moment', 20)->nullable();
            $table->foreignId('user_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->timestamp('annulled_at')->nullable();
            $table->foreignId('annulled_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('annulment_reason')->nullable();

            // A cascata apagaria a evidência junto com o ativo.
            $table->dropForeign(['asset_id']);
            $table->foreign('asset_id')->references('id')->on('assets')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('asset_photos', function (Blueprint $table) {
            $table->dropForeign(['asset_id']);
            $table->foreign('asset_id')->references('id')->on('assets')->cascadeOnDelete();

            $table->dropConstrainedForeignId('maintenance_record_id');
            $table->dropConstrainedForeignId('asset_configuration_change_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('annulled_by');
            $table->dropColumn(['moment', 'annulled_at', 'annulment_reason']);
        });
    }
};
