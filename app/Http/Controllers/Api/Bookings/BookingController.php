<?php

namespace App\Http\Controllers\Api\Bookings;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\Room;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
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
            ])
                ->where('user_id', $request->user()->id)
                ->latest()
                ->paginate(10);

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
            } catch (\Exception $e) {
                // Skip QR generation jika error
            }

            /**
             * GENERATE PDF RECEIPT (Optional)
             */
            try {
                $booking->load([
                    'room.hotel',
                    'room.roomType',
                    'bookingAddons.addon',
                ]);

                $pdf = Pdf::loadView('pdf.receipt', [
                    'booking' => $booking,
                ]);

                $pdfPath = 'receipts/' . $bookingCode . '.pdf';
                Storage::disk('public')->put($pdfPath, $pdf->output());
                $booking->update(['pdf_receipt' => $pdfPath]);
            } catch (\Exception $e) {
                // Skip PDF generation jika error
            }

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
            ])
                ->where('user_id', $request->user()->id)
                ->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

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

    public function destroy(Request $request, $id)
    {
        try {
            $booking = Booking::with('payment')->where('user_id', $request->user()->id)->find($id);

            if (! $booking) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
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
}