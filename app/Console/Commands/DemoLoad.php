<?php

namespace App\Console\Commands;

use App\Services\DemoDataService;

class DemoLoad extends DemoCommand
{
    protected $signature = 'demo:load {--force : Não pede confirmação e permite produção}';

    protected $description = 'Carrega os dados de exemplo';

    public function handle(DemoDataService $demo): int
    {
        if (! $this->allowed('Carregar os dados de exemplo?')) {
            return self::FAILURE;
        }

        $this->info($demo->load() ? 'Dados de exemplo carregados.' : 'Os dados de exemplo já estão carregados.');

        return self::SUCCESS;
    }
}
