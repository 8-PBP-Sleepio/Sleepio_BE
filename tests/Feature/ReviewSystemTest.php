<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_review_with_uploaded_photos_for_completed_booking(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $hotel = Hotel::factory()->create();
        $roomType = RoomType::factory()->create();

        $room = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $booking = Booking::factory()->create([
            'user_id' => $user->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_COMPLETED,
            'check_in' => now()->subDays(3),
            'check_out' => now()->subDay(),
            'total_night' => 2,
        ]);

        $response = $this->actingAs($user, 'sanctum')->post('/api/v1/reviews', [
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => 'Kamarnya bersih dan nyaman.',
            'images' => [
                UploadedFile::fake()->createWithContent(
                    'review-1.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
                ),
                UploadedFile::fake()->createWithContent(
                    'review-2.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=')
                ),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.booking_id', $booking->id)
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.comment', 'Kamarnya bersih dan nyaman.')
            ->assertJsonCount(2, 'data.review_images');

        $this->assertDatabaseHas('reviews', [
            'booking_id' => $booking->id,
            'room_id' => $room->id,
            'user_id' => $user->id,
            'rating' => 5,
        ]);

        foreach ($response->json('data.review_images', []) as $reviewImage) {
            $this->assertTrue(Storage::disk('public')->exists($reviewImage['image_url']));
        }
    }

    public function test_user_can_create_review_for_paid_booking(): void
    {
        $user = User::factory()->create();
        $hotel = Hotel::factory()->create();
        $roomType = RoomType::factory()->create();

        $room = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $booking = Booking::factory()->create([
            'user_id' => $user->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_PAID,
            'check_in' => now()->subDays(3),
            'check_out' => now()->subDay(),
            'total_night' => 2,
        ]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/reviews', [
            'booking_id' => $booking->id,
            'rating' => 4,
            'comment' => 'Booking sudah dibayar dan bisa direview.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.booking_id', $booking->id)
            ->assertJsonPath('data.rating', 4);

        $this->assertDatabaseHas('reviews', [
            'booking_id' => $booking->id,
            'room_id' => $room->id,
            'user_id' => $user->id,
            'rating' => 4,
        ]);
    }

    public function test_user_cannot_review_booking_that_belongs_to_other_user(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $hotel = Hotel::factory()->create();
        $roomType = RoomType::factory()->create();

        $room = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $booking = Booking::factory()->create([
            'user_id' => $owner->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_COMPLETED,
            'check_in' => now()->subDays(3),
            'check_out' => now()->subDay(),
            'total_night' => 2,
        ]);

        $response = $this->actingAs($intruder, 'sanctum')->postJson('/api/v1/reviews', [
            'booking_id' => $booking->id,
            'rating' => 4,
            'comment' => 'Coba review booking orang lain.',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'Forbidden');
    }

    public function test_authenticated_user_can_like_and_comment_on_review(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $hotel = Hotel::factory()->create();
        $roomType = RoomType::factory()->create();

        $room = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $booking = Booking::factory()->create([
            'user_id' => $reviewer->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_COMPLETED,
            'check_in' => now()->subDays(3),
            'check_out' => now()->subDay(),
            'total_night' => 2,
        ]);

        $review = Review::factory()->create([
            'user_id' => $reviewer->id,
            'room_id' => $room->id,
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => 'Mantap.',
        ]);

        $this
            ->actingAs($user, 'sanctum')
            ->postJson("/api/reviews/{$review->id}/like")
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.likes_count', 1)
            ->assertJsonPath('data.is_liked', true);

        $this
            ->actingAs($user, 'sanctum')
            ->postJson("/api/reviews/{$review->id}/comments", [
                'comment' => 'Helpful review.',
            ])
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.comments_count', 1)
            ->assertJsonPath('data.comments.0.comment', 'Helpful review.');
    }
}
