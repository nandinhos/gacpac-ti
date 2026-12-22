<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->unique(['custody_log_id', 'asset_id']);
        });
    }

    public function down(): void
    {
        Schema::table('custody_assets', function (Blueprint $table) {
            $table->dropUnique(['custody_log_id', 'asset_id']);
        });
    }
};
