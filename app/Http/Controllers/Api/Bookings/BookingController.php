<?php

namespace App\Http\Controllers\Api\Bookings;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Room;
use App\Services\BookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookingService) {}

    public function index(Request $request)
    {
        try {
            $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));

            $data = Booking::with(['room.hotel', 'room.roomType', 'bookingAddons.addon', 'payment', 'review'])
                ->where('user_id', $request->user()->id)
                ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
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
                'room_id' => 'required|exists:rooms,id',
                'check_in' => 'required|date|after_or_equal:today',
                'check_out' => 'required|date|after:check_in',
                'guest_total' => 'required|integer|min:1',
                'addons' => 'nullable|array',
                'addons.*.id' => 'required|integer|exists:addons,id',
                'addons.*.qty' => 'required|integer|min:1|max:20',
            ]);

            $data = $this->bookingService->create($request->user(), $validated);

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
            $data = Booking::with([
                'user',
                'room.hotel',
                'room.roomType',
                'room.roomImages',
                'room.facilities',
                'bookingAddons.addon',
                'payment',
                'review.reviewImages',
            ])->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->user_id !== $request->user()->id) {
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
            $data = Booking::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            $validated = $request->validate([
                'status' => ['required', Rule::in(['pending', 'paid', 'completed', 'cancelled'])],
                'qr_code' => 'nullable|string|max:255',
                'pdf_receipt' => 'nullable|string|max:255',
            ]);

            $data = DB::transaction(function () use ($data, $validated) {
                $previousStatus = $data->status;

                if ($validated['status'] !== $previousStatus) {
                    $this->syncRoomAvailabilityForStatusChange($data, $previousStatus, $validated['status']);
                }

                $data->update($validated);

                return $data->refresh()->load(['room.hotel', 'room.roomType', 'bookingAddons.addon', 'payment', 'review']);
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
            $data = Booking::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            if ($data->user_id !== $request->user()->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Forbidden',
                ], 403);
            }

            DB::transaction(function () use ($data): void {
                if ($data->status !== Booking::STATUS_CANCELLED) {
                    $data->room()->lockForUpdate()->first()?->increment('available_room');
                    $data->forceFill(['status' => Booking::STATUS_CANCELLED])->save();
                }

                $data->delete();
            });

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

    private function syncRoomAvailabilityForStatusChange(Booking $booking, string $previousStatus, string $nextStatus): void
    {
        $room = Room::whereKey($booking->room_id)->lockForUpdate()->firstOrFail();

        if ($previousStatus !== Booking::STATUS_CANCELLED && $nextStatus === Booking::STATUS_CANCELLED) {
            $room->increment('available_room');

            return;
        }

        if ($previousStatus === Booking::STATUS_CANCELLED && $nextStatus !== Booking::STATUS_CANCELLED) {
            if ($room->available_room < 1) {
                throw ValidationException::withMessages([
                    'status' => 'Room is not available for reactivating this booking.',
                ]);
            }

            $room->decrement('available_room');
        }
    }
}
