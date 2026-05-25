<?php

namespace Database\Factories;

use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hotel>
 */
class HotelFactory extends Factory
{
    public function definition(): array
    {
        $cities = ['Yogyakarta', 'Jakarta', 'Bandung', 'Bali', 'Surabaya', 'Semarang', 'Malang'];

        return [
            'name' => fake()->company().' Hotel',
            'description' => fake()->paragraphs(3, true),
            'address' => fake()->streetAddress(),
            'city' => fake()->randomElement($cities),
            'latitude' => fake()->latitude(-8.2, -6.0),
            'longitude' => fake()->longitude(106.0, 115.5),
            'thumbnail' => fake()->imageUrl(1280, 720, 'hotel', true),
            'average_rating' => 0,
        ];
    }
}
