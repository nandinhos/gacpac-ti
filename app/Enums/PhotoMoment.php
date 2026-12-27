<?php

namespace App\Enums;

/** Foto com momento é evidência; sem momento é a foto comum do ativo. */
enum PhotoMoment: string
{
    case ANTES = 'ANTES';
    case DEPOIS = 'DEPOIS';
    case ENCONTRADO = 'ENCONTRADO';

    public function label(): string
    {
        return match ($this) {
            self::ANTES => 'Antes',
            self::DEPOIS => 'Depois',
            self::ENCONTRADO => 'Encontrado',
        };
    }
}
