<?php

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    public function definition(): array
    {
        $totalRoom = fake()->numberBetween(3, 12);

        return [
            'hotel_id' => Hotel::factory(),
            'room_type_id' => RoomType::factory(),
            'room_number' => fake()->unique()->numerify('###'),
            'title' => fake()->randomElement(['Cozy', 'Premium', 'City View', 'Garden View', 'Pool Access']).' Room',
            'description' => fake()->paragraphs(2, true),
            'capacity' => fake()->numberBetween(1, 6),
            'price_per_night' => fake()->randomFloat(2, 250000, 2500000),
            'total_room' => $totalRoom,
            'available_room' => fake()->numberBetween(1, $totalRoom),
            'average_rating' => 0,
        ];
    }
}
