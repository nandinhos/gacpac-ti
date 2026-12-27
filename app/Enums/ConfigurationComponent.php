<?php

namespace App\Enums;

enum ConfigurationComponent: string
{
    case PROCESSADOR = 'PROCESSADOR';
    case MEMORIA = 'MEMORIA';
    case ARMAZENAMENTO = 'ARMAZENAMENTO';
    case VIDEO = 'VIDEO';
    case SISTEMA_OPERACIONAL = 'SISTEMA_OPERACIONAL';

    public function label(): string
    {
        return match ($this) {
            self::PROCESSADOR => 'Processador',
            self::MEMORIA => 'Memória',
            self::ARMAZENAMENTO => 'Armazenamento',
            self::VIDEO => 'Vídeo',
            self::SISTEMA_OPERACIONAL => 'Sistema operacional',
        };
    }
}
