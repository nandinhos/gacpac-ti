<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade não é excluído: é anulado, com quem, quando e por quê.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->timestamp('annulled_at')->nullable();
            $table->foreignId('annulled_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('annulment_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('annulled_by');
            $table->dropColumn(['annulled_at', 'annulment_reason']);
        });
    }
};
