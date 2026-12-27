<?php

namespace App\Enums;

enum SealStatus: string
{
    case AUTENTICO = 'AUTENTICO';
    case ALTERADO = 'ALTERADO';
    case OUTRA_CHAVE = 'OUTRA_CHAVE';

    public function label(): string
    {
        return match ($this) {
            self::AUTENTICO => 'Autêntico',
            self::ALTERADO => 'Dados alterados depois da devolução',
            self::OUTRA_CHAVE => 'Selado com outra chave: não dá para conferir aqui',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AUTENTICO => 'green',
            self::ALTERADO => 'red',
            self::OUTRA_CHAVE => 'yellow',
        };
    }
}
