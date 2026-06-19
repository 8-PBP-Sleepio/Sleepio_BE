<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    // Membuat booking baru dalam transaction agar stok kamar, add-on, dan total harga tetap konsisten.
    public function create(User $user, array $payload): Booking
    {
        return DB::transaction(function () use ($user, $payload): Booking {
            $room = Room::query()
                ->with(['hotel', 'roomType'])
                ->whereKey($payload['room_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($room->available_room < 1) {
                throw ValidationException::withMessages([
                    'room_id' => 'Room is not available.',
                ]);
            }

            if ((int) $payload['guest_total'] > $room->capacity) {
                throw ValidationException::withMessages([
                    'guest_total' => 'Guest total exceeds room capacity.',
                ]);
            }

            $checkIn = CarbonImmutable::parse($payload['check_in'])->startOfDay();
            $checkOut = CarbonImmutable::parse($payload['check_out'])->startOfDay();
            $totalNight = (int) $checkIn->diffInDays($checkOut);

            if ($totalNight < 1) {
                throw ValidationException::withMessages([
                    'check_out' => 'Check out must be after check in.',
                ]);
            }

            $addonRows = $this->prepareAddonRows($payload['addons'] ?? []);
            $roomSubtotal = (float) $room->price_per_night * $totalNight;
            $addonSubtotal = $addonRows->sum('subtotal');
            $baseAmount = $roomSubtotal + $addonSubtotal;
            $adminFee = round($baseAmount * (float) config('hotel_booking.admin_fee_rate', 0.05), 2);

            $booking = Booking::create([
                'booking_code' => $this->generateBookingCode(),
                'user_id' => $user->id,
                'room_id' => $room->id,
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'total_night' => $totalNight,
                'guest_total' => $payload['guest_total'],
                'subtotal' => $roomSubtotal,
                'admin_fee' => $adminFee,
                'total_price' => $baseAmount + $adminFee,
                'status' => Booking::STATUS_PENDING,
                'qr_code' => null,
                'pdf_receipt' => null,
            ]);

            $addonRows->each(function (array $addonRow) use ($booking): void {
                BookingAddon::create([
                    'booking_id' => $booking->id,
                    'addon_id' => $addonRow['addon_id'],
                    'qty' => $addonRow['qty'],
                    'subtotal' => $addonRow['subtotal'],
                ]);
            });

            $booking->forceFill([
                'qr_code' => "qrcodes/bookings/{$booking->booking_code}.png",
                'pdf_receipt' => "receipts/{$booking->booking_code}.pdf",
            ])->save();

            $room->decrement('available_room');

            return $booking->load([
                'user',
                'room.hotel',
                'room.roomType',
                'room.roomImages',
                'room.facilities',
                'bookingAddons.addon',
                'payment',
                'review',
            ]);
        });
    }

    // Membuat kode booking unik dengan prefix SLP dan tanggal hari ini.
    public function generateBookingCode(): string
    {
        do {
            $code = 'SLP-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Booking::query()->where('booking_code', $code)->exists());

        return $code;
    }

    /**
     * @return Collection<int, array{addon_id: int, qty: int, subtotal: float}>
     */
    // Menggabungkan add-on yang sama dan menghitung subtotal setiap add-on.
    private function prepareAddonRows(array $addons): Collection
    {
        $requested = collect($addons)
            ->groupBy('id')
            ->map(fn ($rows) => (int) collect($rows)->sum('qty'));

        if ($requested->isEmpty()) {
            return collect();
        }

        $addonModels = Addon::query()
            ->whereIn('id', $requested->keys())
            ->get()
            ->keyBy('id');

        return $requested->map(function (int $qty, int|string $addonId) use ($addonModels): array {
            $addon = $addonModels->get((int) $addonId);

            return [
                'addon_id' => (int) $addonId,
                'qty' => $qty,
                'subtotal' => (float) $addon->price * $qty,
            ];
        })->values();
    }
}
