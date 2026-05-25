<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        $status = fake()->randomElement([
            Payment::STATUS_PENDING,
            Payment::STATUS_SUCCESS,
            Payment::STATUS_FAILED,
        ]);

        return [
            'booking_id' => Booking::factory(),
            'payment_method' => fake()->randomElement(['BCA', 'BRI', 'BNI', 'QRIS']),
            'payment_status' => $status,
            'payment_proof' => $status === Payment::STATUS_PENDING ? null : fake()->imageUrl(640, 960, 'receipt', true),
            'paid_at' => $status === Payment::STATUS_SUCCESS ? now()->subDays(fake()->numberBetween(1, 20)) : null,
            'transaction_id' => $status === Payment::STATUS_SUCCESS ? 'TRX-'.Str::upper(Str::random(10)) : null,
        ];
    }
}
