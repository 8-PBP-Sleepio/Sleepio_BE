<?php

namespace Database\Factories;

use App\Models\Addon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Addon>
 */
class AddonFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement([
                'Breakfast',
                'Airport Pickup',
                'Extra Bed',
                'Late Checkout',
                'Romantic Decoration',
                'Laundry Package',
            ]),
            'price' => fake()->randomFloat(2, 50000, 350000),
        ];
    }
}
