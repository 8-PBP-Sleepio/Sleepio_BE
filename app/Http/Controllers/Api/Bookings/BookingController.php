<?php

namespace App\Http\Controllers\Api\Bookings;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\Room;
use App\Models\User;
use App\Services\ReceiptPdfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        try {
            // Jika tidak login, return empty
            if (!$request->user()) {
                return response()->json([
                    'status' => true,
                    'message' => 'Get successful',
                    'data' => [],
                ], 200);
            }

            $data = Booking::with([
                'room.hotel',
                'room.roomType',
                'bookingAddons.addon',
                'payment',
                'review.user',
                'review.reviewImages',
            ])
                ->where('user_id', $request->user()->id)
                ->latest()
                ->paginate(10);

            $data->getCollection()->transform(
                fn (Booking $booking): Booking => $this->attachReceiptLinks($booking)
            );

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $data,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();

        try {
            $validated = $request->validate([
                'room_id' => 'required|exists:rooms,id',
                'check_in' => 'required|date|after_or_equal:today',
                'check_out' => 'required|date|after:check_in',
                'guest_total' => 'required|integer|min:1',
                'addons' => 'nullable|array',
                'addons.*.id' => 'required|exists:addons,id',
                'addons.*.qty' => 'required|integer|min:1',
            ]);

            $room = Room::with('roomType')->findOrFail($validated['room_id']);

            /**
             * 🔥 PERBAIKAN CHECK ROOM AVAILABILITY
             * Hanya menghitung booking yang sudah PAID (bukan pending)
             * Karena pending belum mengurangi available_room
             */
            $paidBookings = Booking::where('room_id', $room->id)
                ->where('status', 'paid')  // 🔥 Hanya booking yang sudah dibayar
                ->where(function ($query) use ($validated) {
                    $query->whereBetween('check_in', [
                        $validated['check_in'],
                        $validated['check_out'],
                    ])
                    ->orWhereBetween('check_out', [
                        $validated['check_in'],
                        $validated['check_out'],
                    ]);
                })
                ->count();

            // available_room yang tersedia = total stok - booking yang sudah paid
            $availableNow = $room->total_room - $paidBookings;

            if ($availableNow <= 0) {
                return response()->json([
                    'status' => false,
                    'message' => 'Room not available for selected dates. Only ' . $room->total_room . ' room(s) available, but ' . $paidBookings . ' already booked.',
                ], 400);
            }

            /**
             * TOTAL NIGHT
             */
            $totalNight = Carbon::parse($validated['check_in'])
                ->diffInDays($validated['check_out']);

            /**
             * ROOM PRICE
             */
            $roomPrice = $room->price_per_night;
            $roomTotal = $roomPrice * $totalNight;

            /**
             * ADDON TOTAL
             */
            $addonTotal = 0;
            foreach ($validated['addons'] ?? [] as $item) {
                $addon = Addon::find($item['id']);
                $addonTotal += $addon->price * $item['qty'];
            }

            /**
             * GRAND TOTAL
             */
            $grandTotal = $roomTotal + $addonTotal;

            /**
             * BOOKING CODE
             */
            $bookingCode = 'BOOK-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));

            /**
             * GET USER ID - handle jika user tidak login
             */
            $userId = $request->user()?->id;

            // Jika user tidak login, cari atau buat user guest
            if (!$userId) {
                $guestUser = User::where('email', 'guest@example.com')->first();
                if (!$guestUser) {
                    $guestUser = User::create([
                        'name' => 'Guest User',
                        'email' => 'guest@example.com',
                        'password' => bcrypt('password'),
                    ]);
                }
                $userId = $guestUser->id;
            }

            /**
             * CREATE BOOKING
             */
            $booking = Booking::create([
                'booking_code' => $bookingCode,
                'user_id' => $userId,
                'room_id' => $room->id,
                'check_in' => $validated['check_in'],
                'check_out' => $validated['check_out'],
                'guest_total' => $validated['guest_total'],
                'total_night' => $totalNight,
                'subtotal' => $roomTotal,
                'admin_fee' => 0,
                'total_price' => $grandTotal,
                'status' => 'pending',
            ]);

            /**
             * SAVE ADDONS
             */
            foreach ($validated['addons'] ?? [] as $item) {
                $addon = Addon::find($item['id']);
                BookingAddon::create([
                    'booking_id' => $booking->id,
                    'addon_id' => $addon->id,
                    'qty' => $item['qty'],
                    'subtotal' => $addon->price * $item['qty'],
                ]);
            }

            /**
             * GENERATE QR CODE (Optional)
             */
            try {
                $qrImage = QrCode::format('svg')
                    ->size(300)
                    ->generate($bookingCode);

                $qrPath = 'qrcodes/' . $bookingCode . '.svg';
                Storage::disk('public')->put($qrPath, $qrImage);
                $booking->update(['qr_code' => $qrPath]);
            } catch (\Throwable $e) {
                // Skip QR generation jika error
            }

            $booking = $this->attachReceiptLinks($booking);

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'Booking successful',
                'data' => [
                    'id' => $booking->id,
                    'booking_code' => $booking->booking_code,
                    'check_in' => $booking->check_in,
                    'check_out' => $booking->check_out,
                    'total_night' => $booking->total_night,
                    'subtotal' => $booking->subtotal,
                    'admin_fee' => $booking->admin_fee,
                    'total_price' => $booking->total_price,
                    'pdf_receipt' => $booking->pdf_receipt,
                    'receipt_data_url' => $booking->receipt_data_url,
                ],
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    public function show(Request $request, $id)
    {
        try {
            // Jika tidak login, return error
            if (!$request->user()) {
                return response()->json([
                    'status' => false,
                    'message' => 'Unauthorized',
                ], 401);
            }

            $data = Booking::with([
                'room.hotel',
                'room.roomType',
                'bookingAddons.addon',
                'payment',
                'review.user',
                'review.reviewImages',
            ])
                ->where('user_id', $request->user()->id)
                ->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            $data = $this->attachReceiptLinks($data);

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $data,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'status' => 'required|string|in:cancelled',
            ]);

            if ($validated['status'] === Booking::STATUS_CANCELLED) {
                return $this->cancelBooking($request, $id);
            }

            return response()->json([
                'status' => false,
                'message' => 'Unsupported booking update',
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    public function destroy(Request $request, $id)
    {
        return $this->cancelBooking($request, $id);
    }

    public function destroyAddon(Request $request, $bookingId, $addonId)
    {
        DB::beginTransaction();

        try {
            $booking = Booking::with(['bookingAddons.addon', 'payment'])
                ->where('user_id', $request->user()->id)
                ->find($bookingId);

            if (! $booking) {
                DB::rollBack();
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_PAID], true)) {
                DB::rollBack();
                return response()->json([
                    'status' => false,
                    'message' => 'Booking addons can only be edited while booking is pending or paid',
                ], 422);
            }

            if (Carbon::today()->greaterThanOrEqualTo($booking->check_in->startOfDay())) {
                DB::rollBack();
                return response()->json([
                    'status' => false,
                    'message' => 'Booking addons can only be edited before check-in date',
                ], 422);
            }

            $bookingAddon = $booking->bookingAddons->firstWhere('addon_id', (int) $addonId);

            if (! $bookingAddon) {
                DB::rollBack();
                return response()->json([
                    'status' => false,
                    'message' => 'Addon not found in this booking',
                ], 404);
            }

            $refundAmount = (float) $bookingAddon->subtotal;
            $bookingAddon->delete();

            $remainingAddonTotal = BookingAddon::where('booking_id', $booking->id)->sum('subtotal');
            $booking->update([
                'total_price' => (float) $booking->subtotal + (float) $booking->admin_fee + (float) $remainingAddonTotal,
            ]);

            $booking = $this->attachReceiptLinks(
                $booking->refresh()->load([
                    'room.hotel',
                    'room.roomType',
                    'bookingAddons.addon',
                    'payment',
                    'review.user',
                    'review.reviewImages',
                ])
            );

            DB::commit();

            return response()->json([
                'status' => true,
                'message' => $booking->status === Booking::STATUS_PAID
                    ? 'Addon removed successfully. Addon fee will be refunded.'
                    : 'Addon removed successfully.',
                'refund_amount' => $refundAmount,
                'data' => $booking,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    private function cancelBooking(Request $request, $id)
    {
        try {
            $booking = Booking::with('payment')->where('user_id', $request->user()->id)->find($id);

            if (! $booking) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if (in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_COMPLETED], true)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Booking cannot be cancelled',
                ], 422);
            }

            if (Carbon::today()->greaterThanOrEqualTo($booking->check_in->startOfDay())) {
                return response()->json([
                    'status' => false,
                    'message' => 'Booking can only be cancelled before check-in date',
                ], 422);
            }

            // Jika booking sudah paid, kembalikan available_room
            if ($booking->status === 'paid') {
                $room = Room::find($booking->room_id);
                if ($room) {
                    $room->increment('available_room');
                }
            }

            $booking->update([
                'status' => 'cancelled',
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Booking cancelled',
                'data' => $booking,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    public function receipt(Request $request, $id)
    {
        try {
            $booking = Booking::with([
                'user',
                'room.hotel',
                'room.roomType',
                'bookingAddons.addon',
                'payment',
            ])->find($id);

            if (! $booking) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($request->user() && $booking->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            $booking = $this->attachReceiptLinks($booking);

            return response()->json([
                'status' => true,
                'message' => 'Receipt data ready',
                'data' => $this->receiptPayload($booking),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }

    public function publicReceipt(string $bookingCode)
    {
        try {
            $booking = Booking::with([
                'user',
                'room.hotel',
                'room.roomType',
                'bookingAddons.addon',
                'payment',
            ])->where('booking_code', $bookingCode)->first();

            if (! $booking) {
                return response('<!doctype html><html><head><title>Receipt Not Found</title><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="font-family: Arial, sans-serif; padding: 32px;"><h1>404 | NOT FOUND</h1><p>Receipt tidak ditemukan.</p></body></html>', 404)
                    ->header('Content-Type', 'text/html');
            }

            return app(ReceiptPdfService::class)->responseForBooking($booking);
        } catch (\Exception $e) {
            return response('<!doctype html><html><head><title>Receipt Error</title><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="font-family: Arial, sans-serif; padding: 32px;"><h1>Receipt Error</h1><p>Receipt gagal dibuka.</p></body></html>', 500)
                ->header('Content-Type', 'text/html');
        }
    }

    private function attachReceiptLinks(Booking $booking): Booking
    {
        $booking->setAttribute(
            'pdf_receipt_url',
            $booking->pdf_receipt ? Storage::disk('public')->url($booking->pdf_receipt) : null
        );
        $booking->setAttribute('receipt_data_url', route('bookings.receipt', $booking->id));

        if ($booking->relationLoaded('review') && $booking->review?->relationLoaded('reviewImages')) {
            $booking->review->reviewImages->each(function ($image): void {
                $imageUrl = $image->image_url;
                if (! $imageUrl) {
                    return;
                }

                $image->setAttribute('image_url', $this->storageAssetUrl($imageUrl));
            });
        }

        return $booking;
    }

    private function storageAssetUrl(string $path): string
    {
        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }

        $cleanPath = ltrim($path, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, strlen('storage/'));
        }

        return '/storage/'.$cleanPath;
    }

    private function receiptPayload(Booking $booking): array
    {
        $booking->loadMissing([
            'user',
            'room.hotel',
            'room.roomType',
            'bookingAddons.addon',
            'payment',
        ]);

        $room = $booking->room;
        $hotel = $room?->hotel;
        $payment = $booking->payment;
        $addons = $booking->bookingAddons->map(function (BookingAddon $bookingAddon): array {
            return [
                'id' => $bookingAddon->addon_id,
                'name' => $bookingAddon->addon?->name ?? 'Addon',
                'qty' => $bookingAddon->qty,
                'subtotal' => (float) $bookingAddon->subtotal,
            ];
        })->values();

        return [
            'generated_at' => now()->toIso8601String(),
            'barcode_value' => $booking->booking_code,
            'booking' => [
                'id' => $booking->id,
                'order_number' => $booking->booking_code,
                'booking_date' => $booking->created_at?->toIso8601String(),
                'status' => $booking->status,
                'check_in' => $booking->check_in?->toDateString(),
                'check_out' => $booking->check_out?->toDateString(),
                'duration_nights' => $booking->total_night,
                'guest_total' => $booking->guest_total,
            ],
            'guest' => [
                'name' => $booking->user?->name,
                'email' => $booking->user?->email,
                'phone' => $booking->user?->phone,
            ],
            'hotel' => [
                'name' => $hotel?->name,
                'address' => $hotel?->address,
                'city' => $hotel?->city,
            ],
            'room' => [
                'id' => $room?->id,
                'name' => $room?->title,
                'type' => $room?->roomType?->name,
                'price_per_night' => $room ? (float) $room->price_per_night : null,
            ],
            'payment' => [
                'method' => $payment?->payment_method,
                'status' => $payment?->payment_status ?? 'pending',
                'transaction_id' => $payment?->transaction_id,
                'paid_at' => $payment?->paid_at?->toIso8601String(),
            ],
            'addons' => $addons,
            'price_detail' => [
                'room_price' => (float) $booking->subtotal,
                'addons_total' => (float) $booking->bookingAddons->sum('subtotal'),
                'discount' => 0,
                'admin_fee' => (float) $booking->admin_fee,
                'total' => (float) $booking->total_price,
            ],
        ];
    }

}
