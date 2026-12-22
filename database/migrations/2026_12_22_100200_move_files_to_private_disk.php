<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    public function up(): void
    {
        // Na suíte o banco é o de testes, mas o disco é o real: nada é movido aqui
        if (app()->runningUnitTests()) {
            return;
        }

        if (Artisan::call('files:privatize') !== 0) {
            throw new RuntimeException(trim(Artisan::output()));
        }
    }

    public function down(): void
    {
        // Sem volta: os arquivos não devem voltar a ser públicos
    }
};
