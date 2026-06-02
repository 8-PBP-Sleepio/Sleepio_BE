<?php

namespace Database\Seeders;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\Facility;
use App\Models\Hotel;
use App\Models\HotelImage;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\Review;
use App\Models\ReviewImage;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $testUser = User::updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password123'),
            ],
        );

        $users = User::factory(19)->create()->prepend($testUser);

        $facilities = collect([
            ['name' => 'Free WiFi', 'icon' => 'wifi'],
            ['name' => 'Swimming Pool', 'icon' => 'waves'],
            ['name' => 'Parking Area', 'icon' => 'parking-circle'],
            ['name' => 'Breakfast', 'icon' => 'utensils'],
            ['name' => 'Fitness Center', 'icon' => 'dumbbell'],
            ['name' => 'Air Conditioner', 'icon' => 'wind'],
            ['name' => 'Smart TV', 'icon' => 'tv'],
            ['name' => 'Bathtub', 'icon' => 'bath'],
            ['name' => 'Workspace', 'icon' => 'briefcase'],
            ['name' => 'Mini Bar', 'icon' => 'glass-water'],
        ])->map(fn (array $facility) => Facility::updateOrCreate(
            ['name' => $facility['name']],
            $facility,
        ));

        $addons = collect([
            ['name' => 'Breakfast Package', 'price' => 85000],
            ['name' => 'Airport Pickup', 'price' => 200000],
            ['name' => 'Extra Bed', 'price' => 175000],
            ['name' => 'Late Checkout', 'price' => 150000],
            ['name' => 'Romantic Decoration', 'price' => 250000],
            ['name' => 'Laundry Package', 'price' => 120000],
        ])->map(fn (array $addon) => Addon::updateOrCreate(
            ['name' => $addon['name']],
            $addon,
        ));

        $roomTypes = collect(['Standard', 'Superior', 'Deluxe', 'Executive', 'Suite', 'Family'])
            ->map(fn (string $name) => RoomType::firstOrCreate(['name' => $name]));

        $hotels = Hotel::factory(10)->create();

        $hotels->each(function (Hotel $hotel): void {
            HotelImage::factory(3)->create(['hotel_id' => $hotel->id]);
        });

        $rooms = collect();

        for ($index = 1; $index <= 30; $index++) {
            /** @var Hotel $hotel */
            $hotel = $hotels->random();
            $totalRoom = fake()->numberBetween(3, 12);

            $room = Room::factory()->create([
                'hotel_id' => $hotel->id,
                'room_type_id' => $roomTypes->random()->id,
                'room_number' => sprintf('%02d-%03d', $hotel->id, $index),
                'total_room' => $totalRoom,
                'available_room' => fake()->numberBetween(1, $totalRoom),
            ]);

            $room->facilities()->sync($this->randomIds($facilities, fake()->numberBetween(3, 6)));
            RoomImage::factory(3)->create(['room_id' => $room->id]);
            $rooms->push($room);
        }

        for ($index = 1; $index <= 50; $index++) {
            /** @var Room $room */
            $room = $rooms->random();
            /** @var User $user */
            $user = $users->random();
            $totalNight = fake()->numberBetween(1, 5);
            $checkIn = fake()->dateTimeBetween('-2 months', '+1 month');
            $checkOut = (clone $checkIn)->modify("+{$totalNight} days");
            $roomSubtotal = (float) $room->price_per_night * $totalNight;
            $selectedAddons = fake()->boolean(70)
                ? $addons->random(fake()->numberBetween(1, 3))
                : collect();
            $addonRows = $selectedAddons->map(function (Addon $addon): array {
                $qty = fake()->numberBetween(1, 2);

                return [
                    'addon' => $addon,
                    'qty' => $qty,
                    'subtotal' => (float) $addon->price * $qty,
                ];
            });
            $addonSubtotal = $addonRows->sum('subtotal');

            $baseAmount = $roomSubtotal + $addonSubtotal;
            $adminFee = round($baseAmount * 0.05, 2);
            $status = fake()->randomElement([
                Booking::STATUS_PENDING,
                Booking::STATUS_PAID,
                Booking::STATUS_COMPLETED,
                Booking::STATUS_COMPLETED,
                Booking::STATUS_CANCELLED,
            ]);

            $booking = Booking::create([
                'booking_code' => 'SLP-'.$checkIn->format('Ymd').'-'.Str::upper(Str::random(6)),
                'user_id' => $user->id,
                'room_id' => $room->id,
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'total_night' => $totalNight,
                'guest_total' => fake()->numberBetween(1, $room->capacity),
                'subtotal' => $roomSubtotal,
                'admin_fee' => $adminFee,
                'total_price' => $baseAmount + $adminFee,
                'status' => $status,
                'qr_code' => 'qrcodes/bookings/placeholder-'.$index.'.png',
                'pdf_receipt' => 'receipts/placeholder-'.$index.'.pdf',
            ]);

            $addonRows->each(function (array $row) use ($booking): void {
                /** @var Addon $addon */
                $addon = $row['addon'];

                BookingAddon::create([
                    'booking_id' => $booking->id,
                    'addon_id' => $addon->id,
                    'qty' => $row['qty'],
                    'subtotal' => $row['subtotal'],
                ]);
            });

            if ($status !== Booking::STATUS_PENDING) {
                Payment::create([
                    'booking_id' => $booking->id,
                    'payment_method' => fake()->randomElement(['BCA', 'BRI', 'BNI', 'QRIS']),
                    'payment_status' => $status === Booking::STATUS_CANCELLED
                        ? Payment::STATUS_FAILED
                        : Payment::STATUS_SUCCESS,
                    'payment_proof' => fake()->imageUrl(640, 960, 'receipt', true),
                    'paid_at' => $status === Booking::STATUS_CANCELLED ? null : now()->subDays(fake()->numberBetween(1, 30)),
                    'transaction_id' => $status === Booking::STATUS_CANCELLED ? null : 'TRX-'.Str::upper(Str::random(10)),
                ]);
            }

            if ($status === Booking::STATUS_COMPLETED && fake()->boolean(75)) {
                $review = Review::create([
                    'user_id' => $user->id,
                    'room_id' => $room->id,
                    'booking_id' => $booking->id,
                    'rating' => fake()->numberBetween(3, 5),
                    'comment' => fake()->sentence(16),
                ]);

                ReviewImage::factory(fake()->numberBetween(0, 2))->create([
                    'review_id' => $review->id,
                ]);
            }

            Notification::create([
                'user_id' => $user->id,
                'title' => 'Booking '.$booking->booking_code,
                'message' => 'Status booking Anda saat ini: '.$booking->status.'.',
                'type' => 'booking',
                'is_read' => fake()->boolean(45),
            ]);
        }
    }

    /**
     * @param  Collection<int, mixed>  $models
     * @return array<int, int>
     */
    private function randomIds(Collection $models, int $count): array
    {
        return $models->random(min($count, $models->count()))->pluck('id')->all();
    }
}
