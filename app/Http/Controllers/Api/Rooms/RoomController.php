<?php

namespace App\Http\Controllers\Api\Rooms;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Room;
       
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomController extends Controller
{
    public function index(Request $request)
    {
        try {
            $data = $this->paginateRooms($request);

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

    public function hotelIndex(Request $request, Hotel $hotel)
    {
        try {
            $data = $this->paginateRooms($request, $hotel->id);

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
                'hotel_id' => 'required|exists:hotels,id',
                'room_type_id' => 'required|exists:room_types,id',
                'room_number' => [
                    'required',
                    'string',
                    'max:50',
                    Rule::unique('rooms', 'room_number')->where('hotel_id', $request->input('hotel_id')),
                ],
                'title' => 'required|string|max:255',
                'description' => 'required|string',
                'capacity' => 'required|integer|min:1|max:20',
                'price_per_night' => 'required|numeric|min:0',
                'total_room' => 'required|integer|min:1',
                'available_room' => 'required|integer|min:0|lte:total_room',
                'images' => 'nullable|array',
                'images.*' => 'required|string|max:255',
                'facility_ids' => 'nullable|array',
                'facility_ids.*' => 'integer|exists:facilities,id',
            ]);

            $data = DB::transaction(function () use ($validated) {
                $images = $validated['images'] ?? [];
                $facilityIds = $validated['facility_ids'] ?? [];
                unset($validated['images'], $validated['facility_ids']);

                $room = Room::create($validated);

                foreach ($images as $image) {
                    $room->roomImages()->create(['image_url' => $image]);
                }

                if ($facilityIds) {
                    $room->facilities()->sync($facilityIds);
                }

                return $room->load(['hotel', 'roomType', 'roomImages', 'facilities']);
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
            $data = Room::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            $data->load($this->roomDetailRelations());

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

    public function hotelShow(Hotel $hotel, Room $room)
    {
        try {
            if ((int) $room->hotel_id !== (int) $hotel->id) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            $room->load($this->roomDetailRelations());

            return response()->json([
                'status' => true,
                'message' => 'Get successful',
                'data' => $room,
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
            $data = Room::find($id);

            if (! $data) {
                return response()->json([
                    'status' => false,
                    'message' => 'Data not found',
                ], 404);
            }

            $hotelId = $request->input('hotel_id', $data->hotel_id);

            $validated = $request->validate([
                'hotel_id' => 'required|exists:hotels,id',
                'room_type_id' => 'required|exists:room_types,id',
                'room_number' => [
                    'required',
                    'string',
                    'max:50',
                    Rule::unique('rooms', 'room_number')->where('hotel_id', $hotelId)->ignore($data->id),
                ],
                'title' => 'required|string|max:255',
                'description' => 'required|string',
                'capacity' => 'required|integer|min:1|max:20',
                'price_per_night' => 'required|numeric|min:0',
                'total_room' => 'required|integer|min:1',
                'available_room' => 'required|integer|min:0|lte:total_room',
                'images' => 'nullable|array',
                'images.*' => 'required|string|max:255',
                'facility_ids' => 'nullable|array',
                'facility_ids.*' => 'integer|exists:facilities,id',
            ]);

            $data = DB::transaction(function () use ($data, $validated) {
                $images = $validated['images'] ?? null;
                $facilityIds = $validated['facility_ids'] ?? null;
                unset($validated['images'], $validated['facility_ids']);

                $data->update($validated);

                if (is_array($images)) {
                    $data->roomImages()->delete();

                    foreach ($images as $image) {
                        $data->roomImages()->create(['image_url' => $image]);
                    }
                }

                if (is_array($facilityIds)) {
                    $data->facilities()->sync($facilityIds);
                }

                return $data->refresh()->load(['hotel', 'roomType', 'roomImages', 'facilities']);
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
            $data = Room::find($id);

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
  public function getRoomTypesByHotel(Request $request, $hotelId)  // ← PASTIKAN ADA Request $request
{
    try {
        // Ambil room types yang memiliki rooms di hotel tertentu
        $roomTypes = RoomType::whereHas('rooms', function($query) use ($hotelId) {
            $query->where('hotel_id', $hotelId);
        })
        ->with(['rooms' => function($query) use ($hotelId) {
            $query->where('hotel_id', $hotelId);
        }])
        ->get();
        
        // Format response
        $data = $roomTypes->map(function($roomType) use ($hotelId) {
            $rooms = $roomType->rooms->where('hotel_id', $hotelId);
            $firstRoom = $rooms->first();
            
            return [
                'id' => $roomType->id,
                'name' => $roomType->name,
                'description' => $roomType->description ?? '',
                'min_price' => (float) $rooms->min('price_per_night'),
                'max_price' => (float) $rooms->max('price_per_night'),
                'capacity' => $firstRoom ? ($firstRoom->capacity ?? 2) : 2,  // 🔥 AMBIL DARI ROOM
                'available_rooms' => $rooms->sum('available_room'),
                'sample_room_id' => $firstRoom ? $firstRoom->id : 0,
                'images' => $firstRoom && $firstRoom->roomImages ? $firstRoom->roomImages->pluck('image_url') : [],
                'facilities' => $roomType->facilities ?? [],
            ];
        });
        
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
        ], 500);
    }
}

    private function paginateRooms(Request $request, ?int $hotelId = null)
    {
        $perPage = min((int) $request->query('per_page', 10), (int) config('hotel_booking.max_pagination_per_page', 50));
        $search = $request->query('search');

        return Room::with(['hotel', 'roomType', 'roomImages', 'facilities'])
            ->when($search, function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('title', 'LIKE', "%{$search}%")
                        ->orWhere('description', 'LIKE', "%{$search}%")
                        ->orWhereHas('hotel', fn ($hotelQuery) => $hotelQuery->where('name', 'LIKE', "%{$search}%"));
                });
            })
            ->when($hotelId, fn ($query) => $query->where('hotel_id', $hotelId))
            ->when($request->query('room_type_id'), fn ($query, $roomTypeId) => $query->where('room_type_id', $roomTypeId))
            ->when($request->query('capacity'), fn ($query, $capacity) => $query->where('capacity', '>=', $capacity))
            ->when($request->query('min_price'), fn ($query, $minPrice) => $query->where('price_per_night', '>=', $minPrice))
            ->when($request->query('max_price'), fn ($query, $maxPrice) => $query->where('price_per_night', '<=', $maxPrice))
            ->when($request->boolean('available_only'), fn ($query) => $query->where('available_room', '>', 0))
            ->orderByDesc('average_rating')
            ->latest()
            ->paginate($perPage);
    }

    private function roomDetailRelations(): array
    {
        return [
            'hotel.hotelImages',
            'roomType',
            'roomImages',
            'facilities',
            'reviews.user',
            'reviews.reviewImages',
        ];
    }
}
