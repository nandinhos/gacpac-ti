<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

abstract class DemoCommand extends Command
{
    /**
     * Com --force não pergunta nada. Sem ele, produção é recusada e o resto pede confirmação.
     */
    protected function allowed(string $question): bool
    {
        if ($this->option('force')) {
            return true;
        }

        if ($this->laravel->environment('production')) {
            $this->error('Recusado em produção. Use --force se for isso mesmo.');

            return false;
        }

        if (! $this->confirm($question)) {
            $this->warn('Cancelado. Nada foi alterado.');

            return false;
        }

        return true;
    }
}
