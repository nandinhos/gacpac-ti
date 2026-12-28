<?php

namespace Database\Factories;

use App\Enums\DischargeReason;
use App\Models\Asset;
use App\Models\AssetDischarge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetDischarge>
 */
class AssetDischargeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory(),
            'user_id' => User::factory(),
            'reason' => DischargeReason::OBSOLETO,
            'justification' => 'Sem suporte do fabricante e sem uso.',
            'document_path' => 'asset-discharges/exemplo.pdf',
            'document_name' => 'termo-de-descarga.pdf',
            'document_mime' => 'application/pdf',
            'sha256' => hash('sha256', 'exemplo'),
        ];
    }
}
