<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WishlistAndMyBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_add_view_and_remove_wishlist(): void
    {
        $user = User::factory()->create();
        $hotel = Hotel::factory()->create([
            'name' => 'Sleepio Saved Hotel',
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->postJson('/api/wishlist', [
                'hotel_id' => $hotel->id,
            ])
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Wishlist added')
            ->assertJsonPath('data.id', $hotel->id)
            ->assertJsonPath('data.is_wishlisted', true);

        $this->assertDatabaseHas('wishlists', [
            'user_id' => $user->id,
            'hotel_id' => $hotel->id,
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->getJson('/api/wishlist')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $hotel->id)
            ->assertJsonPath('data.data.0.is_wishlisted', true);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->getJson('/api/history')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $hotel->id);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->deleteJson('/api/wishlist/'.$hotel->id)
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('message', 'Wishlist removed')
            ->assertJsonPath('data.id', $hotel->id)
            ->assertJsonPath('data.is_wishlisted', false);

        $this->assertDatabaseMissing('wishlists', [
            'user_id' => $user->id,
            'hotel_id' => $hotel->id,
        ]);
    }

    public function test_hotel_catalog_marks_authenticated_user_wishlist_state(): void
    {
        $user = User::factory()->create();
        $savedHotel = Hotel::factory()->create([
            'name' => 'Sleepio Favorite',
            'average_rating' => 5,
        ]);
        $otherHotel = Hotel::factory()->create([
            'name' => 'Sleepio Regular',
            'average_rating' => 4,
        ]);

        Wishlist::create([
            'user_id' => $user->id,
            'hotel_id' => $savedHotel->id,
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->getJson('/api/hotels?per_page=10')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $savedHotel->id)
            ->assertJsonPath('data.data.0.is_wishlisted', true)
            ->assertJsonPath('data.data.1.id', $otherHotel->id)
            ->assertJsonPath('data.data.1.is_wishlisted', false);
    }

    public function test_my_bookings_only_returns_authenticated_user_bookings(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $roomType = RoomType::factory()->create();
        $hotel = Hotel::factory()->create();
        $room = Room::factory()->create([
            'hotel_id' => $hotel->id,
            'room_type_id' => $roomType->id,
        ]);

        $booking = Booking::factory()->create([
            'user_id' => $user->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_PAID,
        ]);

        Booking::factory()->create([
            'user_id' => $otherUser->id,
            'room_id' => $room->id,
            'status' => Booking::STATUS_PAID,
        ]);

        $this
            ->withHeader('Authorization', $this->bearerToken($user))
            ->getJson('/api/my-bookings')
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $booking->id)
            ->assertJsonPath('data.data.0.user_id', $user->id);
    }

    private function bearerToken(User $user): string
    {
        return 'Bearer '.$user->createToken('wishlist-test')->plainTextToken;
    }
}
