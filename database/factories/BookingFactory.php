<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        $checkIn = fake()->dateTimeBetween('-2 months', '+2 months');
        $totalNight = fake()->numberBetween(1, 5);
        $checkOut = (clone $checkIn)->modify("+{$totalNight} days");
        $subtotal = fake()->randomFloat(2, 350000, 5000000);
        $adminFee = round($subtotal * 0.05, 2);

        return [
            'booking_code' => 'SLP-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'user_id' => User::factory(),
            'room_id' => Room::factory(),
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'total_night' => $totalNight,
            'guest_total' => fake()->numberBetween(1, 4),
            'subtotal' => $subtotal,
            'admin_fee' => $adminFee,
            'total_price' => $subtotal + $adminFee,
            'status' => fake()->randomElement([
                Booking::STATUS_PENDING,
                Booking::STATUS_PAID,
                Booking::STATUS_COMPLETED,
                Booking::STATUS_CANCELLED,
            ]),
            'qr_code' => null,
            'pdf_receipt' => null,
        ];
    }
}
