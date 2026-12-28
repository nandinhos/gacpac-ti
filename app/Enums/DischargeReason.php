<?php

namespace App\Enums;

/** Por que o ativo saiu da carga. */
enum DischargeReason: string
{
    case OBSOLETO = 'OBSOLETO';
    case AVARIADO = 'AVARIADO';

    public function label(): string
    {
        return match ($this) {
            self::OBSOLETO => 'Obsoleto',
            self::AVARIADO => 'Avariado, sem conserto',
        };
    }
}
