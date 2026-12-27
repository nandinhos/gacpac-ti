<?php

namespace App\Enums;

enum MaintenanceType: string
{
    case PREVENTIVA = 'preventiva';
    case CORRETIVA = 'corretiva';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
