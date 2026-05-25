<?php

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\HotelImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HotelImage>
 */
class HotelImageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'image_url' => fake()->imageUrl(1280, 720, 'hotel', true),
        ];
    }
}
