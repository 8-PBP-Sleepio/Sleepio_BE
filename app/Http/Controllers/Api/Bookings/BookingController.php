<?php

namespace App\Http\Controllers\Api\Bookings;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class BookingController extends Controller
{
    // Mengambil daftar booking milik user yang sedang login.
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

    // Membuat booking baru dari kamar, tanggal menginap, jumlah tamu, dan add-on.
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

    // Mengambil detail satu booking milik user yang sedang login.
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

    // Mengubah status booking, saat ini dipakai untuk proses cancel booking.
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

    // Membatalkan booking lewat endpoint delete.
    public function destroy(Request $request, $id)
    {
        return $this->cancelBooking($request, $id);
    }

    // Menghapus add-on dari booking yang masih bisa diedit sebelum check-in.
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

    // Menjalankan aturan pembatalan booking dan mengubah status menjadi cancelled.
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

    // Mengambil payload receipt booking untuk user yang berhak mengaksesnya.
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

    // Menampilkan receipt publik berdasarkan booking code, biasanya dibuka dari QR.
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

            $payload = $this->receiptPayload($booking);

            return response($this->receiptHtml($payload), 200)
                ->header('Content-Type', 'text/html');
        } catch (\Exception $e) {
            return response('<!doctype html><html><head><title>Receipt Error</title><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="font-family: Arial, sans-serif; padding: 32px;"><h1>Receipt Error</h1><p>Receipt gagal dibuka.</p></body></html>', 500)
                ->header('Content-Type', 'text/html');
        }
    }

    // Menambahkan URL receipt dan menormalkan URL gambar review pada data booking.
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

    // Mengubah path file storage menjadi URL yang bisa dipakai frontend.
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

    // Membentuk struktur data receipt dari booking, guest, hotel, room, payment, dan add-on.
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

    // Membuat halaman HTML sederhana untuk menampilkan receipt publik.
    private function receiptHtml(array $payload): string
    {
        $booking = $payload['booking'];
        $guest = $payload['guest'];
        $hotel = $payload['hotel'];
        $room = $payload['room'];
        $payment = $payload['payment'];
        $price = $payload['price_detail'];
        $addons = $payload['addons'];

        $money = fn ($value): string => 'Rp '.number_format((float) $value, 0, ',', '.');
        $date = function ($value): string {
            if (! $value) {
                return '-';
            }

            return Carbon::parse($value)->format('d M Y');
        };
        $escape = fn ($value): string => e((string) ($value ?? '-'));

        $addonRows = collect($addons)->map(function (array $addon) use ($escape, $money): string {
            return '<div class="row"><span>'.$escape($addon['name']).' x'.$escape($addon['qty']).'</span><strong>'.$money($addon['subtotal']).'</strong></div>';
        })->implode('');

        if ($addonRows === '') {
            $addonRows = '<div class="row muted"><span>No add-ons</span><strong>Rp 0</strong></div>';
        }

        return '<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sleepio Receipt '.$escape($booking['order_number']).'</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; padding: 24px; font-family: Arial, sans-serif; background: #f3f5f9; color: #1f2937; }
    .receipt { max-width: 440px; margin: 0 auto; background: #fff; border-radius: 14px; overflow: hidden; box-shadow: 0 10px 35px rgba(15, 23, 42, .14); }
    .hero { background: #214da6; color: #fff; padding: 28px 28px 34px; }
    .brand { font-size: 28px; font-weight: 800; letter-spacing: .5px; }
    .subtitle { margin-top: 6px; opacity: .9; font-size: 13px; }
    .content { padding: 24px 28px 28px; }
    h1 { margin: 0 0 6px; font-size: 22px; }
    h2 { margin: 22px 0 10px; padding: 9px 12px; background: #e9eef8; border-radius: 8px; font-size: 13px; letter-spacing: .8px; text-transform: uppercase; }
    .code { color: #214da6; font-weight: 800; margin-bottom: 16px; }
    .row { display: flex; justify-content: space-between; gap: 18px; padding: 7px 0; font-size: 14px; border-bottom: 1px solid #eef2f7; }
    .row span { color: #667085; }
    .row strong { text-align: right; font-weight: 700; }
    .muted span, .muted strong { color: #98a2b3; }
    .total { margin-top: 12px; padding-top: 14px; border-top: 2px solid #d8e0ef; display: flex; justify-content: space-between; align-items: center; }
    .total span { font-weight: 800; }
    .total strong { font-size: 22px; color: #214da6; }
    .footer { padding: 18px 28px 26px; text-align: center; color: #667085; font-size: 12px; }
    @media print { body { background: #fff; padding: 0; } .receipt { box-shadow: none; border-radius: 0; } }
  </style>
</head>
<body>
  <main class="receipt">
    <section class="hero">
      <div class="brand">Sleepio</div>
      <div class="subtitle">Hotel Booking Receipt</div>
    </section>
    <section class="content">
      <h1>Booking Receipt</h1>
      <div class="code">'.$escape($booking['order_number']).'</div>

      <h2>Booking Details</h2>
      <div class="row"><span>Booking Date</span><strong>'.$date($booking['booking_date']).'</strong></div>
      <div class="row"><span>Status</span><strong>'.$escape($booking['status']).'</strong></div>
      <div class="row"><span>Guest</span><strong>'.$escape($guest['name']).'</strong></div>
      <div class="row"><span>Email</span><strong>'.$escape($guest['email']).'</strong></div>
      <div class="row"><span>Phone</span><strong>'.$escape($guest['phone']).'</strong></div>

      <h2>Hotel Details</h2>
      <div class="row"><span>Hotel</span><strong>'.$escape($hotel['name']).'</strong></div>
      <div class="row"><span>Room</span><strong>'.$escape($room['name']).'</strong></div>
      <div class="row"><span>Type</span><strong>'.$escape($room['type']).'</strong></div>
      <div class="row"><span>Address</span><strong>'.$escape($hotel['address']).'</strong></div>
      <div class="row"><span>Check-in</span><strong>'.$date($booking['check_in']).'</strong></div>
      <div class="row"><span>Check-out</span><strong>'.$date($booking['check_out']).'</strong></div>
      <div class="row"><span>Duration</span><strong>'.$escape($booking['duration_nights']).' Nights</strong></div>

      <h2>Payment</h2>
      <div class="row"><span>Method</span><strong>'.$escape($payment['method']).'</strong></div>
      <div class="row"><span>Payment Status</span><strong>'.$escape($payment['status']).'</strong></div>
      <div class="row"><span>Room Price</span><strong>'.$money($price['room_price']).'</strong></div>
      '.$addonRows.'
      <div class="row"><span>Admin Fee</span><strong>'.$money($price['admin_fee']).'</strong></div>
      <div class="total"><span>Total Paid</span><strong>'.$money($price['total']).'</strong></div>
    </section>
    <section class="footer">Show this receipt during check-in. Thank you for booking with Sleepio.</section>
  </main>
</body>
</html>';
    }
}
