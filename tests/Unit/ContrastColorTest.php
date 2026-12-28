<?php

namespace Tests\Unit;

use App\Traits\WithContrastColor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContrastColorTest extends TestCase
{
    public static function cores(): array
    {
        return [
            'azul médio pede preto: branco daria 3,7:1' => ['#3b82f6', '#000000'],
            'azul da identidade pede branco' => ['#002776', '#ffffff'],
            'amarelo pede preto' => ['#facc15', '#000000'],
            'vazio' => ['', '#000000'],
            'valor inválido' => ['#zzzzzz', '#000000'],
        ];
    }

    #[DataProvider('cores')]
    public function test_picks_the_text_color_with_the_higher_contrast(string $fundo, string $texto): void
    {
        $this->assertSame($texto, (new class
        {
            use WithContrastColor;
        })->getContrastColor($fundo));
    }
}
