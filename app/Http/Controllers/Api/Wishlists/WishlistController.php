<?php

namespace App\Http\Controllers\Api\Wishlists;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WishlistController extends Controller
{
    public function index(Request $request)
    {
        try {
            $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));

            $data = Wishlist::with('hotel.hotelImages')
                ->where('user_id', $request->user()->id)
                ->whereHas('hotel')
                ->latest()
                ->paginate($perPage);

            $data->getCollection()->transform(
                fn (Wishlist $wishlist): Hotel => $this->hotelPayload($wishlist->hotel, $wishlist->id, true)
            );

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $data,
            ], 200, [], JSON_PRESERVE_ZERO_FRACTION);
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
            $validated = $this->validateHotel($request);

            $wishlist = Wishlist::firstOrCreate([
                'user_id' => $request->user()->id,
                'hotel_id' => $validated['hotel_id'],
            ]);

            $hotel = Hotel::with('hotelImages')->findOrFail($validated['hotel_id']);

            return response()->json([
                'status' => true,
                'message' => $wishlist->wasRecentlyCreated ? 'Wishlist added' : 'Hotel already in wishlist',
                'data' => $this->hotelPayload($hotel, $wishlist->id, true),
            ], $wishlist->wasRecentlyCreated ? 201 : 200, [], JSON_PRESERVE_ZERO_FRACTION);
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

    public function toggle(Request $request)
    {
        try {
            $validated = $this->validateHotel($request);

            $hotel = Hotel::with('hotelImages')->findOrFail($validated['hotel_id']);
            $wishlist = Wishlist::where('user_id', $request->user()->id)
                ->where('hotel_id', $hotel->id)
                ->first();

            if ($wishlist) {
                $wishlist->delete();

                return response()->json([
                    'status' => true,
                    'message' => 'Wishlist removed',
                    'data' => $this->hotelPayload($hotel, null, false),
                ], 200, [], JSON_PRESERVE_ZERO_FRACTION);
            }

            $wishlist = Wishlist::create([
                'user_id' => $request->user()->id,
                'hotel_id' => $hotel->id,
            ]);

            return response()->json([
                'status' => true,
                'message' => 'Wishlist added',
                'data' => $this->hotelPayload($hotel, $wishlist->id, true),
            ], 201, [], JSON_PRESERVE_ZERO_FRACTION);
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

    public function destroy(Request $request, ?Hotel $hotel = null)
    {
        try {
            if (! $hotel) {
                $validated = $this->validateHotel($request);
                $hotel = Hotel::with('hotelImages')->findOrFail($validated['hotel_id']);
            } else {
                $hotel->load('hotelImages');
            }

            $deleted = Wishlist::where('user_id', $request->user()->id)
                ->where('hotel_id', $hotel->id)
                ->delete();

            if (! $deleted) {
                return response()->json([
                    'status' => false,
                    'message' => 'Wishlist not found',
                ], 404);
            }

            return response()->json([
                'status' => true,
                'message' => 'Wishlist removed',
                'data' => $this->hotelPayload($hotel, null, false),
            ], 200, [], JSON_PRESERVE_ZERO_FRACTION);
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

    private function validateHotel(Request $request): array
    {
        return $request->validate([
            'hotel_id' => [
                'required',
                'integer',
                Rule::exists('hotels', 'id')->whereNull('deleted_at'),
            ],
        ]);
    }

    private function hotelPayload(Hotel $hotel, ?int $wishlistId, bool $isWishlisted): Hotel
    {
        $hotel->setAttribute('wishlist_id', $wishlistId);
        $hotel->setAttribute('is_wishlisted', $isWishlisted);

        return $hotel;
    }
}
