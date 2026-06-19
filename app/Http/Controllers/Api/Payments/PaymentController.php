<?php

namespace App\Http\Controllers\Api\Payments;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    // Mengambil daftar payment milik booking user yang sedang login.
    public function index(Request $request)
    {
        try {
            $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));

            $data = Payment::with(['booking.room.hotel'])
                ->whereHas('booking', fn ($query) => $query->where('user_id', $request->user()->id))
                ->when($request->query('payment_status'), fn ($query, $status) => $query->where('payment_status', $status))
                ->latest()
                ->paginate($perPage);

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Membuat payment untuk booking dan mengubah status booking jika pembayaran sukses.
    public function store(Request $request)
{
    try {
        $validated = $request->validate([
            'booking_id' => 'required|exists:bookings,id|unique:payments,booking_id',
            'payment_method' => ['required', Rule::in(['BCA', 'BRI', 'BNI', 'QRIS'])],
            'payment_status' => ['nullable', Rule::in(['pending', 'success', 'failed'])],
            'payment_proof' => 'nullable|string|max:255',
            'transaction_id' => 'nullable|string|max:255|unique:payments,transaction_id',
        ]);

        $booking = Booking::find($validated['booking_id']);

        if (! $booking) {
            return response()->json([
                'status' => false,
                'message' => 'Data not found',
            ], 404);
        }

        // 🔥 HAPUS ATAU COMMENT VALIDASI USER INI
        // if ($booking->user_id !== $request->user()?->id) {
        //     return response()->json([
        //         'status' => false,
        //         'message' => 'Forbidden',
        //     ], 403);
        // }

        $data = DB::transaction(function () use ($validated, $booking) {
            $validated['payment_status'] ??= Payment::STATUS_PENDING;

            if ($validated['payment_status'] === Payment::STATUS_SUCCESS) {
                $validated['paid_at'] = now();
                $validated['transaction_id'] ??= 'TRX-' . Str::upper(Str::random(10));
                
                // Kurangi available_room
                $room = Room::find($booking->room_id);
                if ($room && $room->available_room > 0) {
                    $room->decrement('available_room');
                }
            }

            $payment = Payment::create($validated);
            $this->syncBookingStatus($payment);

            return $payment->load(['booking.room.hotel']);
        });

        return response()->json([
            'status' => true,
            'message' => 'Create successful',
            'data' => $data,
        ], 201);
        
    } catch (ValidationException $e) {
        return response()->json([
            'status' => false,
            'message' => 'Validation failed',
            'errors' => $e->errors(),
        ], 422);
    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => 'Something went wrong',
            'error' => $e->getMessage(),
        ], 400);
    }
}

    // Mengambil detail payment beserta booking dan add-on-nya.
    public function show(Request $request, $id)
    {
        try {
            $data = Payment::with(['booking.room.hotel', 'booking.bookingAddons.addon'])->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->booking->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Mengubah data payment dan menyesuaikan stok kamar serta status booking.
    public function update(Request $request, $id)
    {
        try {
            $data = Payment::with('booking')->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->booking->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            $validated = $request->validate([
                'payment_method' => ['required', Rule::in(['BCA', 'BRI', 'BNI', 'QRIS'])],
                'payment_status' => ['required', Rule::in(['pending', 'success', 'failed'])],
                'payment_proof' => 'nullable|string|max:255',
                'transaction_id' => ['nullable', 'string', 'max:255', Rule::unique('payments', 'transaction_id')->ignore($data->id)],
            ]);

            $data = DB::transaction(function () use ($data, $validated) {
                $oldStatus = $data->payment_status;
                $newStatus = $validated['payment_status'];
                $room = Room::find($data->booking->room_id);
                
                // Jika status berubah menjadi SUCCESS (dari pending/failed)
                if ($newStatus === Payment::STATUS_SUCCESS && $oldStatus !== Payment::STATUS_SUCCESS) {
                    $validated['paid_at'] = $data->paid_at ?? now();
                    $validated['transaction_id'] ??= $data->transaction_id ?? 'TRX-' . Str::upper(Str::random(10));
                    
                    // Kurangi available_room
                    if ($room && $room->available_room > 0) {
                        $room->decrement('available_room');
                    }
                }
                
                // Jika status berubah dari SUCCESS ke FAILED atau PENDING
                if ($oldStatus === Payment::STATUS_SUCCESS && $newStatus !== Payment::STATUS_SUCCESS) {
                    // Kembalikan available_room
                    if ($room) {
                        $room->increment('available_room');
                    }
                }

                $data->update($validated);
                $this->syncBookingStatus($data);

                return $data->refresh()->load(['booking.room.hotel']);
            });

            return response()->json([
                'status' => true,
                'message' => 'Update successful',
                'data' => $data,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Menghapus payment dan mengembalikan stok kamar jika payment sebelumnya sukses.
    public function destroy(Request $request, $id)
    {
        try {
            $data = Payment::with('booking')->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->booking->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            // Jika payment success, kembalikan available_room sebelum hapus
            if ($data->payment_status === Payment::STATUS_SUCCESS) {
                $room = Room::find($data->booking->room_id);
                if ($room) {
                    $room->increment('available_room');
                }
            }

            $data->delete();

            return response()->json([
                'status' => true,
                'message' => 'Delete successful',
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    // Menyinkronkan status booking berdasarkan status payment.
    private function syncBookingStatus(Payment $payment): void
    {
        $payment->loadMissing('booking');

        // Jika payment success, update booking status menjadi PAID
        if ($payment->payment_status === Payment::STATUS_SUCCESS && $payment->booking->status === Booking::STATUS_PENDING) {
            $payment->booking->forceFill(['status' => Booking::STATUS_PAID])->save();
        }
        
        // Jika payment failed, booking status tetap PENDING
        if ($payment->payment_status === Payment::STATUS_FAILED && $payment->booking->status === Booking::STATUS_PENDING) {
            // Booking tetap pending, bisa dicoba bayar lagi
            // Tidak ada perubahan status
        }
    }
}
