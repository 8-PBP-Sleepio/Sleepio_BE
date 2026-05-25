<?php

namespace App\Http\Controllers\Api\Payments;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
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

            if ($booking->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            $data = DB::transaction(function () use ($validated) {
                $validated['payment_status'] ??= Payment::STATUS_PENDING;

                if ($validated['payment_status'] === Payment::STATUS_SUCCESS) {
                    $validated['paid_at'] = now();
                    $validated['transaction_id'] ??= 'TRX-'.Str::upper(Str::random(10));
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
                if ($validated['payment_status'] === Payment::STATUS_SUCCESS) {
                    $validated['paid_at'] = $data->paid_at ?? now();
                    $validated['transaction_id'] ??= $data->transaction_id ?? 'TRX-'.Str::upper(Str::random(10));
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

    private function syncBookingStatus(Payment $payment): void
    {
        $payment->loadMissing('booking');

        if ($payment->payment_status === Payment::STATUS_SUCCESS && $payment->booking->status === Booking::STATUS_PENDING) {
            $payment->booking->forceFill(['status' => Booking::STATUS_PAID])->save();
        }
    }
}
