<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Quem conferiu as peças na baixa de um ativo modificado, e quando. */
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->timestamp('upgrade_parts_checked_at')->nullable();
            $table->foreignId('upgrade_parts_checked_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('upgrade_parts_checked_by');
            $table->dropColumn('upgrade_parts_checked_at');
        });
    }
};
