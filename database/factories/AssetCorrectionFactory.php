<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetCorrection>
 */
class AssetCorrectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory(),
            'user_id' => User::factory(),
            'corrected_fields' => ['model' => ['old' => 'Vostro 3880', 'new' => 'Vostro 3888']],
            'justification' => 'Erro de digitação no cadastro.',
            'document_path' => 'asset-corrections/exemplo.pdf',
            'document_name' => 'nota-fiscal.pdf',
            'document_mime' => 'application/pdf',
        ];
    }
}
