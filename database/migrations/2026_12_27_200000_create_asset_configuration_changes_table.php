<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_configuration_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->index()->constrained()->restrictOnDelete();
            $table->string('component', 30);
            $table->string('value');
            $table->string('source', 20);
            $table->date('date');
            // Excluir usuário não pode apagar o histórico nem o autor dele.
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            // Só em UPGRADE; upgrade não é excluído.
            $table->foreignId('maintenance_record_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->timestamp('annulled_at')->nullable();
            $table->foreignId('annulled_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('annulment_reason')->nullable();
            $table->timestamp('created_at');
            $table->boolean('is_demo')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_configuration_changes');
    }
};
