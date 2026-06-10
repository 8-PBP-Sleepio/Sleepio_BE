<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HotelCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_see_recommended_hotels_sorted_by_average_rating(): void
    {
        $roomType = RoomType::factory()->create();
        $guest = User::factory()->create();

        $topHotel = Hotel::factory()->create([
            'name' => 'Sleepio Malioboro',
            'city' => 'Yogyakarta',
            'address' => 'Jl. Malioboro No. 1',
        ]);

        $topRoomA = Room::factory()->create([
            'hotel_id' => $topHotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $topRoomB = Room::factory()->create([
            'hotel_id' => $topHotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $topBookingA = Booking::factory()->create([
            'user_id' => $guest->id,
            'room_id' => $topRoomA->id,
            'status' => Booking::STATUS_COMPLETED,
        ]);

        $topBookingB = Booking::factory()->create([
            'user_id' => $guest->id,
            'room_id' => $topRoomB->id,
            'status' => Booking::STATUS_COMPLETED,
        ]);

        Review::create([
            'user_id' => $guest->id,
            'room_id' => $topRoomA->id,
            'booking_id' => $topBookingA->id,
            'rating' => 5,
            'comment' => 'Sangat nyaman.',
        ]);

        Review::create([
            'user_id' => $guest->id,
            'room_id' => $topRoomB->id,
            'booking_id' => $topBookingB->id,
            'rating' => 4,
            'comment' => 'Bagus dan bersih.',
        ]);

        $lowerHotel = Hotel::factory()->create([
            'name' => 'Sleepio Braga',
            'city' => 'Bandung',
            'address' => 'Jl. Braga No. 10',
        ]);

        $lowerRoom = Room::factory()->create([
            'hotel_id' => $lowerHotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $lowerBooking = Booking::factory()->create([
            'user_id' => $guest->id,
            'room_id' => $lowerRoom->id,
            'status' => Booking::STATUS_COMPLETED,
        ]);

        Review::create([
            'user_id' => $guest->id,
            'room_id' => $lowerRoom->id,
            'booking_id' => $lowerBooking->id,
            'rating' => 3,
            'comment' => 'Cukup oke.',
        ]);

        $response = $this->getJson('/api/v1/hotels?per_page=10');

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.data.0.id', $topHotel->id)
            ->assertJsonPath('data.data.0.average_rating', 4.5)
            ->assertJsonPath('data.data.1.id', $lowerHotel->id)
            ->assertJsonPath('data.data.1.average_rating', 3.0);
    }

    public function test_user_can_search_hotel_by_location(): void
    {
        Hotel::factory()->create([
            'name' => 'Sleepio Malioboro',
            'city' => 'Yogyakarta',
            'address' => 'Jl. Malioboro No. 1',
        ]);

        Hotel::factory()->create([
            'name' => 'Sleepio Braga',
            'city' => 'Bandung',
            'address' => 'Jl. Braga No. 10',
        ]);

        $response = $this->getJson('/api/v1/hotels?search=malioboro&per_page=10');

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Sleepio Malioboro')
            ->assertJsonPath('data.data.0.city', 'Yogyakarta');
    }
}