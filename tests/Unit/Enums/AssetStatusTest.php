<?php

namespace Tests\Unit\Enums;

use App\Enums\AssetStatus;
use PHPUnit\Framework\TestCase;

class AssetStatusTest extends TestCase
{
    public function test_enum_has_the_five_uppercase_values(): void
    {
        $this->assertSame(
            ['DISPONIVEL', 'EM_USO', 'MANUTENCAO', 'BAIXADO', 'EXTRAVIADO'],
            array_column(AssetStatus::cases(), 'value')
        );
    }

    public function test_every_status_has_portuguese_label_and_badge_colors(): void
    {
        $this->assertSame(
            ['Disponível', 'Em Uso', 'Manutenção', 'Baixado', 'Extraviado'],
            array_map(fn (AssetStatus $status) => $status->label(), AssetStatus::cases())
        );

        foreach (AssetStatus::cases() as $status) {
            $this->assertStringContainsString('bg-', $status->color());
            $this->assertStringContainsString('background:', $status->pdfStyle());
        }
    }
}
