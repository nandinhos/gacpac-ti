<?php

namespace Database\Factories;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Models\Asset;
use App\Models\AssetConfigurationChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetConfigurationChange>
 */
class AssetConfigurationChangeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory()->state(['type' => 'COMPUTADOR']),
            'component' => ConfigurationComponent::MEMORIA,
            'value' => '8 GB DDR4',
            'source' => ConfigurationSource::FABRICA,
            'date' => now()->toDateString(),
            'user_id' => User::factory(),
        ];
    }
}
