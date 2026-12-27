<?php

namespace App\Enums;

enum ConfigurationSource: string
{
    case FABRICA = 'FABRICA';
    case LEVANTAMENTO = 'LEVANTAMENTO';
    case UPGRADE = 'UPGRADE';

    public function label(): string
    {
        return match ($this) {
            self::FABRICA => 'De fábrica',
            self::LEVANTAMENTO => 'Levantamento',
            self::UPGRADE => 'Upgrade',
        };
    }
}
