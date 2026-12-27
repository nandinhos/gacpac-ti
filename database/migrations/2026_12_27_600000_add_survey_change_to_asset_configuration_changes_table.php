<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Junta as linhas de um mesmo levantamento: as fotos ficam na primeira, e as demais apontam para ela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asset_configuration_changes', function (Blueprint $table) {
            $table->foreignId('survey_change_id')->nullable()->index()->constrained('asset_configuration_changes');
        });
    }

    public function down(): void
    {
        Schema::table('asset_configuration_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('survey_change_id');
        });
    }
};
