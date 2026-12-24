<?php

namespace Database\Factories;

use App\Models\InventoryRecord;
use App\Models\UncataloguedItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UncataloguedItem>
 */
class UncataloguedItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inventory_id' => InventoryRecord::factory(),
            'description' => $this->faker->sentence(),
            'location' => $this->faker->word(),
            'found_date' => now(),
        ];
    }
}
