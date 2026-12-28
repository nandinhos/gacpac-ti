<?php

namespace App\Traits;

trait WithContrastColor
{
    /** Preto ou branco, o que contrastar mais com a cor de fundo (luminância relativa da WCAG). */
    public function getContrastColor($hexColor): string
    {
        if (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hexColor)) {
            return '#000000';
        }

        [$r, $g, $b] = array_map(function (string $canal): float {
            $c = hexdec($canal) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hexColor, 1), 2));

        // Acima deste ponto o preto contrasta mais que o branco
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b > 0.179 ? '#000000' : '#ffffff';
    }
}
