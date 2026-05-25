<?php

namespace Database\Factories;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingAddon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingAddon>
 */
class BookingAddonFactory extends Factory
{
    public function definition(): array
    {
        $qty = fake()->numberBetween(1, 3);
        $price = fake()->randomFloat(2, 50000, 350000);

        return [
            'booking_id' => Booking::factory(),
            'addon_id' => Addon::factory(),
            'qty' => $qty,
            'subtotal' => $qty * $price,
        ];
    }
}
