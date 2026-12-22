<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeFiles extends Command
{
    protected $signature = 'files:privatize';

    protected $description = 'Move termos assinados e fotos de ativos do disco público para o privado';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $moved = 0;
        $failed = 0;

        foreach (['signed-documents', 'asset-photos'] as $directory) {
            foreach ($public->allFiles($directory) as $path) {
                // Só apaga o original depois de a cópia estar gravada
                if ($private->writeStream($path, $public->readStream($path))) {
                    $public->delete($path);
                    $moved++;
                } else {
                    $this->error("Não foi possível mover: {$path}");
                    $failed++;
                }
            }
        }

        $this->info("Arquivos movidos para o disco privado: {$moved}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
