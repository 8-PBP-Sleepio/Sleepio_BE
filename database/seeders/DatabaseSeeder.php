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
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $faker = fake('en_US');
        $testUser = LoginUserSeeder::seedUser();

        $users = collect($this->englishUsers())
            ->map(fn (array $user): User => User::updateOrCreate(
                ['email' => $user['email']],
                [
                    ...$user,
                    'password' => 'password',
                ],
            ))
            ->prepend($testUser);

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
        ])->map(fn (array $facility): Facility => Facility::create($facility));

        $addons = collect([
            ['name' => 'Breakfast Package', 'price' => 85000],
            ['name' => 'Airport Pickup', 'price' => 200000],
            ['name' => 'Extra Bed', 'price' => 175000],
            ['name' => 'Late Checkout', 'price' => 150000],
            ['name' => 'Romantic Decoration', 'price' => 250000],
            ['name' => 'Laundry Package', 'price' => 120000],
        ])->map(fn (array $addon): Addon => Addon::create($addon));

        $roomTypes = collect(['Standard', 'Superior', 'Deluxe', 'Executive', 'Suite', 'Family'])
            ->map(fn (string $name): RoomType => RoomType::create(['name' => $name]));

        $hotelImagePools = $this->hotelImagePools();
        $hotels = collect($this->hotelSeeds())
            ->map(function (array $hotelSeed, int $index) use ($hotelImagePools): Hotel {
                $images = $hotelImagePools[$index % count($hotelImagePools)];
                $hotel = Hotel::create([
                    ...$hotelSeed,
                    'thumbnail' => $images[0],
                    'average_rating' => 0,
                ]);

                foreach ($images as $imageUrl) {
                    HotelImage::create([
                        'hotel_id' => $hotel->id,
                        'image_url' => $imageUrl,
                    ]);
                }

                return $hotel;
            });

        $rooms = collect();
        $roomTitles = $this->roomTitles();
        $roomDescriptions = $this->roomDescriptions();
        $roomImagePools = $this->roomImagePools();
        $roomPrices = [450000, 575000, 725000, 850000, 1050000, 1350000, 1800000, 2250000];

        for ($index = 1; $index <= 30; $index++) {
            /** @var Hotel $hotel */
            $hotel = $hotels->random();
            /** @var RoomType $roomType */
            $roomType = $roomTypes->random();
            $totalRoom = $faker->numberBetween(3, 12);

            $room = Room::create([
                'hotel_id' => $hotel->id,
                'room_type_id' => $roomType->id,
                'room_number' => sprintf('%02d-%03d', $hotel->id, $index),
                'title' => $faker->randomElement($roomTitles),
                'description' => $faker->randomElement($roomDescriptions),
                'capacity' => $faker->numberBetween(1, 6),
                'price_per_night' => $faker->randomElement($roomPrices),
                'total_room' => $totalRoom,
                'available_room' => $faker->numberBetween(1, $totalRoom),
                'average_rating' => 0,
            ]);

            $room->facilities()->sync($this->randomIds($facilities, $faker->numberBetween(3, 6)));

            foreach ($roomImagePools[$index % count($roomImagePools)] as $imageUrl) {
                RoomImage::create([
                    'room_id' => $room->id,
                    'image_url' => $imageUrl,
                ]);
            }

            $rooms->push($room);
        }

        $reviewComments = $this->reviewComments();
        $reviewImageUrls = $this->reviewImageUrls();

        for ($index = 1; $index <= 50; $index++) {
            /** @var Room $room */
            $room = $rooms->random();
            /** @var User $user */
            $user = $users->random();
            $totalNight = $faker->numberBetween(1, 5);
            $checkIn = $faker->dateTimeBetween('-2 months', '+1 month');
            $checkOut = (clone $checkIn)->modify("+{$totalNight} days");
            $roomSubtotal = (float) $room->price_per_night * $totalNight;
            $selectedAddons = $faker->boolean(70)
                ? $addons->random($faker->numberBetween(1, 3))
                : collect();
            $addonRows = $selectedAddons->map(function (Addon $addon) use ($faker): array {
                $qty = $faker->numberBetween(1, 2);

                return [
                    'addon' => $addon,
                    'qty' => $qty,
                    'subtotal' => (float) $addon->price * $qty,
                ];
            });
            $addonSubtotal = $addonRows->sum('subtotal');

            $baseAmount = $roomSubtotal + $addonSubtotal;
            $adminFee = round($baseAmount * 0.05, 2);
            $status = $faker->randomElement([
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
                'guest_total' => $faker->numberBetween(1, $room->capacity),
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
                    'payment_method' => $faker->randomElement(['BCA', 'BRI', 'BNI', 'QRIS']),
                    'payment_status' => $status === Booking::STATUS_CANCELLED
                        ? Payment::STATUS_FAILED
                        : Payment::STATUS_SUCCESS,
                    'payment_proof' => 'payment-proofs/'.$booking->booking_code.'.jpg',
                    'paid_at' => $status === Booking::STATUS_CANCELLED ? null : now()->subDays($faker->numberBetween(1, 30)),
                    'transaction_id' => $status === Booking::STATUS_CANCELLED ? null : 'TRX-'.Str::upper(Str::random(10)),
                ]);
            }

            if ($status === Booking::STATUS_COMPLETED && $faker->boolean(75)) {
                $review = Review::create([
                    'user_id' => $user->id,
                    'room_id' => $room->id,
                    'booking_id' => $booking->id,
                    'rating' => $faker->numberBetween(3, 5),
                    'comment' => $faker->randomElement($reviewComments),
                ]);

                foreach (array_slice($reviewImageUrls, 0, $faker->numberBetween(0, 2)) as $imageUrl) {
                    ReviewImage::create([
                        'review_id' => $review->id,
                        'image_url' => $imageUrl,
                    ]);
                }
            }

            Notification::create([
                'user_id' => $user->id,
                'title' => 'Booking '.$booking->booking_code,
                'message' => 'Your booking status is now '.$this->statusLabel($booking->status).'.',
                'type' => 'booking',
                'is_read' => $faker->boolean(45),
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

    /**
     * @return array<int, array<string, string>>
     */
    private function englishUsers(): array
    {
        return [
            ['name' => 'Ava Miller', 'email' => 'ava.miller@example.com', 'phone' => '081234560101'],
            ['name' => 'Benjamin Carter', 'email' => 'benjamin.carter@example.com', 'phone' => '081234560102'],
            ['name' => 'Chloe Anderson', 'email' => 'chloe.anderson@example.com', 'phone' => '081234560103'],
            ['name' => 'Daniel Brooks', 'email' => 'daniel.brooks@example.com', 'phone' => '081234560104'],
            ['name' => 'Emily Watson', 'email' => 'emily.watson@example.com', 'phone' => '081234560105'],
            ['name' => 'Ethan Cooper', 'email' => 'ethan.cooper@example.com', 'phone' => '081234560106'],
            ['name' => 'Grace Bennett', 'email' => 'grace.bennett@example.com', 'phone' => '081234560107'],
            ['name' => 'Henry Collins', 'email' => 'henry.collins@example.com', 'phone' => '081234560108'],
            ['name' => 'Isabella Reed', 'email' => 'isabella.reed@example.com', 'phone' => '081234560109'],
            ['name' => 'James Parker', 'email' => 'james.parker@example.com', 'phone' => '081234560110'],
            ['name' => 'Kayla Morgan', 'email' => 'kayla.morgan@example.com', 'phone' => '081234560111'],
            ['name' => 'Liam Turner', 'email' => 'liam.turner@example.com', 'phone' => '081234560112'],
            ['name' => 'Mia Roberts', 'email' => 'mia.roberts@example.com', 'phone' => '081234560113'],
            ['name' => 'Noah Sullivan', 'email' => 'noah.sullivan@example.com', 'phone' => '081234560114'],
            ['name' => 'Olivia Hughes', 'email' => 'olivia.hughes@example.com', 'phone' => '081234560115'],
            ['name' => 'Ryan Foster', 'email' => 'ryan.foster@example.com', 'phone' => '081234560116'],
            ['name' => 'Sophia Hayes', 'email' => 'sophia.hayes@example.com', 'phone' => '081234560117'],
            ['name' => 'Thomas Walker', 'email' => 'thomas.walker@example.com', 'phone' => '081234560118'],
            ['name' => 'Victoria Price', 'email' => 'victoria.price@example.com', 'phone' => '081234560119'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function hotelSeeds(): array
    {
        return [
            [
                'name' => 'Raffles Jakarta',
                'description' => 'A luxury hotel in Kuningan with spacious rooms, personal service, and easy access to Jakarta business districts.',
                'address' => 'Jl. Prof. DR. Satrio Kav. 3-5, Kuningan',
                'city' => 'Jakarta',
                'latitude' => -6.2247000,
                'longitude' => 106.8256000,
            ],
            [
                'name' => 'Aksara Heritage Yogyakarta',
                'description' => 'A heritage-style stay near Malioboro, ideal for guests who want to enjoy the cultural charm of Yogyakarta.',
                'address' => 'Jl. Dagen No. 45, Gedong Tengen',
                'city' => 'Yogyakarta',
                'latitude' => -7.7927000,
                'longitude' => 110.3658000,
            ],
            [
                'name' => 'Braga City Hotel',
                'description' => 'A modern hotel in central Bandung with views of Braga and quick access to cafes and art galleries.',
                'address' => 'Jl. Braga No. 99, Sumur Bandung',
                'city' => 'Bandung',
                'latitude' => -6.9175000,
                'longitude' => 107.6098000,
            ],
            [
                'name' => 'Segara Nusa Resort',
                'description' => 'A tropical Bali resort with a swimming pool, spa, and a calm atmosphere for families or couples.',
                'address' => 'Jl. Pantai Mengiat No. 18, Nusa Dua',
                'city' => 'Bali',
                'latitude' => -8.8089000,
                'longitude' => 115.2252000,
            ],
            [
                'name' => 'Tunjungan Grand Surabaya',
                'description' => 'A business hotel near Tunjungan Plaza with comfortable rooms, local dining, and complete meeting facilities.',
                'address' => 'Jl. Basuki Rahmat No. 12, Genteng',
                'city' => 'Surabaya',
                'latitude' => -7.2654000,
                'longitude' => 112.7419000,
            ],
            [
                'name' => 'Lawang Sewu Boutique Stay',
                'description' => 'A boutique hotel in Semarang with warm interiors, close to Kota Lama and local culinary spots.',
                'address' => 'Jl. Pemuda No. 73, Sekayu',
                'city' => 'Semarang',
                'latitude' => -6.9838000,
                'longitude' => 110.4100000,
            ],
            [
                'name' => 'Kayutangan Urban Hotel',
                'description' => 'An urban-style hotel in Malang with easy access to Kayutangan Heritage and souvenir centers.',
                'address' => 'Jl. Basuki Rahmat No. 21, Klojen',
                'city' => 'Malang',
                'latitude' => -7.9819000,
                'longitude' => 112.6303000,
            ],
            [
                'name' => 'Dago Highland Hotel',
                'description' => 'A cool highland hotel in North Bandung with hillside views and fresh air.',
                'address' => 'Jl. Bukit Pakar Timur No. 88, Dago',
                'city' => 'Bandung',
                'latitude' => -6.8585000,
                'longitude' => 107.6306000,
            ],
            [
                'name' => 'Malioboro Prime Hotel',
                'description' => 'A practical hotel near Malioboro with clean rooms, local breakfast, and friendly service.',
                'address' => 'Jl. Malioboro No. 52, Suryatmajan',
                'city' => 'Yogyakarta',
                'latitude' => -7.7933000,
                'longitude' => 110.3669000,
            ],
            [
                'name' => 'Kemang Garden Suites',
                'description' => 'An apartment-style hotel in South Jakarta with spacious rooms, a small kitchen, and green lounge areas.',
                'address' => 'Jl. Kemang Raya No. 17, Mampang Prapatan',
                'city' => 'Jakarta',
                'latitude' => -6.2607000,
                'longitude' => 106.8149000,
            ],
        ];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function hotelImagePools(): array
    {
        return [
            [
                'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1582719508461-905c673771fd?auto=format&fit=crop&w=1280&q=80',
            ],
            [
                'https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1590490360182-c33d57733427?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1564501049412-61c2a3083791?auto=format&fit=crop&w=1280&q=80',
            ],
            [
                'https://images.unsplash.com/photo-1571896349842-33c89424de2d?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1520250497591-112f2f40a3f4?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1445019980597-93fa8acb246c?auto=format&fit=crop&w=1280&q=80',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function roomTitles(): array
    {
        return [
            'Cozy Room',
            'City View Room',
            'Balcony Room',
            'Poolside Room',
            'Family Suite',
            'Deluxe Room',
            'Business Room',
            'Premium Suite',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function roomDescriptions(): array
    {
        return [
            'A spacious room with a comfortable bed, warm lighting, a work desk, and a clean bathroom.',
            'A great choice for a short staycation with complete facilities and a calm atmosphere.',
            'A modern room with air conditioning, smart TV, fast WiFi, and easy access to hotel facilities.',
            'A comfortable room for small families, complete with a seating area and generous storage.',
        ];
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function roomImagePools(): array
    {
        return [
            [
                'https://images.unsplash.com/photo-1631049307264-da0ec9d70304?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1618773928121-c32242e63f39?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1595526114035-0d45ed16cfbf?auto=format&fit=crop&w=1280&q=80',
            ],
            [
                'https://images.unsplash.com/photo-1590490359683-658d3d23f972?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1566665797739-1674de7a421a?auto=format&fit=crop&w=1280&q=80',
                'https://images.unsplash.com/photo-1587985064135-0366536eab42?auto=format&fit=crop&w=1280&q=80',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function reviewComments(): array
    {
        return [
            'The room was clean, the staff were friendly, and the hotel location was very strategic.',
            'Breakfast was tasty with a good selection of local dishes.',
            'Check-in was fast, the room smelled fresh, and the facilities matched the photos.',
            'Perfect for a family holiday. The kids loved the swimming pool.',
            'The price was worth the facilities. I would stay here again.',
            'The city view from the room was beautiful, especially at night.',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function reviewImageUrls(): array
    {
        return [
            'https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=960&q=80',
            'https://images.unsplash.com/photo-1609949279531-cf48d64bed89?auto=format&fit=crop&w=960&q=80',
            'https://images.unsplash.com/photo-1618220179428-22790b461013?auto=format&fit=crop&w=960&q=80',
        ];
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            Booking::STATUS_PENDING => 'pending payment',
            Booking::STATUS_PAID => 'paid',
            Booking::STATUS_COMPLETED => 'completed',
            Booking::STATUS_CANCELLED => 'cancelled',
            default => $status,
        };
    }
}
