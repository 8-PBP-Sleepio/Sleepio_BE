<?php

namespace App\Http\Controllers\Api\Reviews;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        try {
            $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));

            $data = Review::with(['user', 'room.hotel', 'reviewImages'])
                ->when($request->query('room_id'), fn ($query, $roomId) => $query->where('room_id', $roomId))
                ->when($request->query('hotel_id'), fn ($query, $hotelId) => $query->whereHas('room', fn ($roomQuery) => $roomQuery->where('hotel_id', $hotelId)))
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
                'booking_id' => 'required|exists:bookings,id',
                'rating' => 'required|integer|min:1|max:5',
                'comment' => 'nullable|string',
                'image_urls' => 'nullable|array',
                'image_urls.*' => 'required|string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            ]);

            $booking = Booking::with('review')->find($validated['booking_id']);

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

            if ($booking->status !== Booking::STATUS_COMPLETED) {
                return response()->json([
                    'status' => false,
                    'message' => 'Only completed bookings can be reviewed',
                ], 422);
            }

            if ($booking->review) {
                return response()->json([
                    'status' => false,
                    'message' => 'This booking already has a review',
                ], 422);
            }

            $data = DB::transaction(function () use ($request, $booking, $validated) {
                $imageUrls = $validated['image_urls'] ?? [];
                $imageFiles = $request->file('images', []);

                $review = Review::create([
                    'user_id' => $request->user()->id,
                    'room_id' => $booking->room_id,
                    'booking_id' => $booking->id,
                    'rating' => $validated['rating'],
                    'comment' => $validated['comment'] ?? null,
                ]);

                foreach ($imageUrls as $imageUrl) {
                    $review->reviewImages()->create(['image_url' => $imageUrl]);
                }

                foreach ($imageFiles as $imageFile) {
                    $path = $imageFile->store('uploads/reviews', 'public');
                    $review->reviewImages()->create(['image_url' => $path]);
                }

                return $review->load(['user', 'room.hotel', 'booking', 'reviewImages']);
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

    public function show($id)
    {
        try {
            $data = Review::with(['user', 'room.hotel', 'booking', 'reviewImages'])->find($id);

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
                'message' => 'Something went wrong',
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $data = Review::find($id);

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
                'rating' => 'required|integer|min:1|max:5',
                'comment' => 'nullable|string',
                'image_urls' => 'nullable|array',
                'image_urls.*' => 'required|string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            ]);

            $data = DB::transaction(function () use ($data, $request, $validated) {
                $imageUrls = $validated['image_urls'] ?? [];
                $imageFiles = $request->file('images', []);
                unset($validated['image_urls']);

                $data->update($validated);

                if ($imageUrls !== [] || $imageFiles !== []) {
                    $data->reviewImages()->delete();

                    foreach ($imageUrls as $imageUrl) {
                        $data->reviewImages()->create(['image_url' => $imageUrl]);
                    }

                    foreach ($imageFiles as $imageFile) {
                        $path = $imageFile->store('uploads/reviews', 'public');
                        $data->reviewImages()->create(['image_url' => $path]);
                    }
                }

                return $data->refresh()->load(['user', 'room.hotel', 'booking', 'reviewImages']);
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
            $data = Review::find($id);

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
}
