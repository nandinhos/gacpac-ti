<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A configuração do computador no momento da entrega. Cautela antiga fica sem ela. */
    public function up(): void
    {
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->json('configuration')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->dropColumn('configuration');
        });
    }
};
