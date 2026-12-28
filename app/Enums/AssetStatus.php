<?php

namespace App\Enums;

enum AssetStatus: string
{
    case DISPONIVEL = 'DISPONIVEL';
    case EM_USO = 'EM_USO';
    case MANUTENCAO = 'MANUTENCAO';
    case BAIXADO = 'BAIXADO';
    case EXTRAVIADO = 'EXTRAVIADO';

    /** O que o formulário e a API gravam. `BAIXADO` só a descarga põe, e nada tira. */
    public static function selectable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status !== self::BAIXADO));
    }

    public function label(): string
    {
        return match ($this) {
            self::DISPONIVEL => 'Disponível',
            self::EM_USO => 'Em Uso',
            self::MANUTENCAO => 'Manutenção',
            self::BAIXADO => 'Baixado',
            self::EXTRAVIADO => 'Extraviado',
        };
    }

    /**
     * Classes Tailwind do selo nas telas.
     */
    public function color(): string
    {
        return match ($this) {
            self::DISPONIVEL => 'bg-green-100 text-green-800',
            self::EM_USO => 'bg-blue-100 text-blue-800',
            self::MANUTENCAO => 'bg-orange-100 text-orange-800',
            self::BAIXADO => 'bg-red-800 text-red-100',
            self::EXTRAVIADO => 'bg-gray-100 text-gray-800',
        };
    }

    /**
     * As mesmas cores em CSS: o DomPDF não carrega o Tailwind.
     */
    public function pdfStyle(): string
    {
        return match ($this) {
            self::DISPONIVEL => 'background: #dcfce7; color: #166534;',
            self::EM_USO => 'background: #dbeafe; color: #1e40af;',
            self::MANUTENCAO => 'background: #ffedd5; color: #9a3412;',
            self::BAIXADO => 'background: #991b1b; color: #fee2e2;',
            self::EXTRAVIADO => 'background: #f3f4f6; color: #1f2937;',
        };
    }
}
