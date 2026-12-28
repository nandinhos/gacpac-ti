<?php

namespace App\Enums;

/** Por que o ativo saiu da carga. */
enum DischargeReason: string
{
    case OBSOLETO = 'OBSOLETO';
    case AVARIADO = 'AVARIADO';
    case CADASTRO_INDEVIDO = 'CADASTRO_INDEVIDO';

    public function label(): string
    {
        return match ($this) {
            self::OBSOLETO => 'Obsoleto',
            self::AVARIADO => 'Avariado, sem conserto',
            self::CADASTRO_INDEVIDO => 'Cadastro indevido (duplicado ou errado)',
        };
    }
}
