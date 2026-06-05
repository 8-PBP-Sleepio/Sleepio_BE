<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Facility;
use App\Models\Hotel;
use App\Models\Review;
use App\Models\ReviewImage;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_rooms_for_a_specific_hotel(): void
    {
        $hotel = Hotel::factory()->create();
        $otherHotel = Hotel::factory()->create();
        $roomType = RoomType::factory()->create();

        $facilityA = Facility::factory()->create();
        $facilityB = Facility::factory()->create();

        $targetRoom = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
            'average_rating' => 4.5,
        ]);

        RoomImage::factory()->count(2)->create(['room_id' => $targetRoom->id]);
        $targetRoom->facilities()->attach([$facilityA->id, $facilityB->id]);

        Room::factory()->create([
            'hotel_id' => $otherHotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $response = $this->getJson("/api/v1/hotels/{$hotel->id}/rooms");

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.data.0.id', $targetRoom->id)
            ->assertJsonPath('data.data.0.hotel_id', $hotel->id)
            ->assertJsonPath('data.data.0.average_rating', 4.5)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonCount(2, 'data.data.0.room_images')
            ->assertJsonCount(2, 'data.data.0.facilities');
    }

    public function test_user_can_view_room_detail_with_reviews_and_review_images(): void
    {
        $hotel = Hotel::factory()->create();
        $roomType = RoomType::factory()->create();
        $reviewer = User::factory()->create();

        $room = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
        ]);

        RoomImage::factory()->count(2)->create(['room_id' => $room->id]);

        $booking = Booking::factory()->create([
            'user_id' => $reviewer->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_COMPLETED,
        ]);

        $review = Review::create([
            'user_id' => $reviewer->id,
            'room_id' => $room->id,
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => 'Kamarnya sangat nyaman.',
        ]);

        ReviewImage::factory()->count(2)->create(['review_id' => $review->id]);

        $response = $this->getJson("/api/v1/hotels/{$hotel->id}/rooms/{$room->id}");

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.id', $room->id)
            ->assertJsonPath('data.hotel_id', $hotel->id)
            ->assertJsonPath('data.reviews.0.rating', 5)
            ->assertJsonPath('data.reviews.0.comment', 'Kamarnya sangat nyaman.')
            ->assertJsonPath('data.reviews.0.user.id', $reviewer->id)
            ->assertJsonCount(1, 'data.reviews')
            ->assertJsonCount(2, 'data.room_images')
            ->assertJsonCount(2, 'data.reviews.0.review_images');
    }
}