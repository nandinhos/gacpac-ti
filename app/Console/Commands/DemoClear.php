<?php

namespace App\Console\Commands;

use App\Services\DemoDataService;

class DemoClear extends DemoCommand
{
    protected $signature = 'demo:clear {--force : Não pede confirmação e permite produção}';

    protected $description = 'Remove somente os dados de exemplo';

    public function handle(DemoDataService $demo): int
    {
        if (! $this->allowed('Apagar todos os dados de exemplo?')) {
            return self::FAILURE;
        }

        $conflicts = $demo->clear();

        if ($conflicts !== []) {
            $this->error('Nada foi apagado. Há registros reais que dependem de dados de exemplo:');

            foreach ($conflicts as $conflict) {
                $this->line("- {$conflict}");
            }

            return self::FAILURE;
        }

        $this->info('Dados de exemplo removidos.');

        return self::SUCCESS;
    }
}
