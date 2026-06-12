<?php

namespace App\Http\Controllers\Api\Hotels;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Review;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HotelController extends Controller
{
    public function index(Request $request)
    {
        try {
            $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));

            $data = $this->paginateHotels($request, $perPage);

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
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'required|string',
                'address' => 'required|string|max:255',
                'city' => 'required|string|max:100',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'thumbnail' => 'nullable|string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'required|string|max:255',
            ]);

            $data = DB::transaction(function () use ($validated) {
                $images = $validated['images'] ?? [];
                unset($validated['images']);

                $hotel = Hotel::create($validated);

                foreach ($images as $image) {
                    $hotel->hotelImages()->create(['image_url' => $image]);
                }

                return $hotel->load('hotelImages');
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
            $data = Hotel::with([
                'hotelImages',
                'rooms.roomType',
                'rooms.roomImages',
                'rooms.facilities',
                'rooms.reviews.user',
                'rooms.reviews.reviewImages',
            ])->find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            $this->appendWishlistState(collect([$data]), $this->authenticatedUserId());

            $ratingDistribution = Review::whereHas('room', fn ($q) => $q->where('hotel_id', $id))
                ->select('rating', DB::raw('count(*) as total'))
                ->groupBy('rating')
                ->orderByDesc('rating')
                ->get()
                ->keyBy('rating')
                ->map(fn ($item) => $item->total);

            $distribution = [];
            for ($i = 5; $i >= 1; $i--) {
                $distribution[$i] = $ratingDistribution->get($i, 0);
            }

            $recentReviews = Review::with(['user', 'reviewImages'])
                ->whereHas('room', fn ($q) => $q->where('hotel_id', $id))
                ->latest()
                ->limit(3)
                ->get();

            $totalReviews = Review::whereHas('room', fn ($q) => $q->where('hotel_id', $id))->count();

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $data,
                'rating_distribution' => $distribution,
                'recent_reviews' => $recentReviews,
                'total_reviews' => $totalReviews,
            ], 200, [], JSON_PRESERVE_ZERO_FRACTION);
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
            $data = Hotel::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'required|string',
                'address' => 'required|string|max:255',
                'city' => 'required|string|max:100',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'thumbnail' => 'nullable|string|max:255',
                'images' => 'nullable|array',
                'images.*' => 'required|string|max:255',
            ]);

            $data = DB::transaction(function () use ($data, $validated) {
                $images = $validated['images'] ?? null;
                unset($validated['images']);

                $data->update($validated);

                if (is_array($images)) {
                    $data->hotelImages()->delete();

                    foreach ($images as $image) {
                        $data->hotelImages()->create(['image_url' => $image]);
                    }
                }

                return $data->refresh()->load('hotelImages');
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

    public function destroy($id)
    {
        try {
            $data = Hotel::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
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

    private function paginateHotels(Request $request, int $perPage)
    {
        $search = trim((string) $request->query('search', ''));
        $city = $request->query('city');

        $lat = $request->query('lat');
        $lng = $request->query('lng');

        $query = Hotel::with('hotelImages')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'LIKE', "%{$search}%")
                        ->orWhere('city', 'LIKE', "%{$search}%")
                        ->orWhere('address', 'LIKE', "%{$search}%");
                });
            })
            ->when($city, fn ($query, $city) => $query->where('city', $city));

        if ($lat && $lng) {
            $query->selectRaw('*, ( 6371 * acos( cos( radians(?) ) * cos( radians( latitude ) ) * cos( radians( longitude ) - radians(?) ) + sin( radians(?) ) * sin( radians( latitude ) ) ) ) AS distance', [$lat, $lng, $lat])
                  ->having('distance', '<', 50)
                  ->orderBy('distance');
        } else {
            $query->orderByDesc('average_rating');
        }

        $data = $query->latest()->paginate($perPage);
        $this->appendWishlistState($data->getCollection(), $this->authenticatedUserId());

        return $data;
    }

    private function authenticatedUserId(): ?int
    {
        return auth('sanctum')->id();
    }

    private function appendWishlistState($hotels, ?int $userId): void
    {
        $wishlistHotelIds = [];

        if ($userId && $hotels->isNotEmpty()) {
            $wishlistHotelIds = Wishlist::where('user_id', $userId)
                ->whereIn('hotel_id', $hotels->pluck('id'))
                ->pluck('hotel_id')
                ->all();
        }

        $wishlistLookup = array_flip($wishlistHotelIds);

        $hotels->each(function (Hotel $hotel) use ($wishlistLookup): void {
            $hotel->setAttribute('is_wishlisted', isset($wishlistLookup[$hotel->id]));
        });
    }
}
