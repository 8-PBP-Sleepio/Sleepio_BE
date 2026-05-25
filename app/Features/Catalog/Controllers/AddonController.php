<?php

namespace App\Features\Catalog\Controllers;

use App\Features\Catalog\Requests\StoreAddonRequest;
use App\Features\Catalog\Requests\UpdateAddonRequest;
use App\Features\Catalog\Resources\AddonResource;
use App\Features\Shared\Concerns\RespondsWithApi;
use App\Http\Controllers\Controller;
use App\Models\Addon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddonController extends Controller
{
    use RespondsWithApi;x

    public function index(Request $request): JsonResponse
    {
        $perPage = min((int) $request->integer('per_page', 20), (int) config('hotel_booking.max_pagination_per_page', 50));
        $addons = Addon::query()->orderBy('name')->paginate($perPage)->withQueryString();

        return $this->paginatedResponse($addons, AddonResource::class, 'Addons retrieved successfully.');
    }

    public function show(Addon $addon): JsonResponse
    {
        return $this->successResponse('Addon retrieved successfully.', new AddonResource($addon));
    }

    public function store(StoreAddonRequest $request): JsonResponse
    {
        $addon = Addon::create($request->validated());

        return $this->successResponse('Addon created successfully.', new AddonResource($addon), 201);
    }

    public function update(UpdateAddonRequest $request, Addon $addon): JsonResponse
    {
        $addon->update($request->validated());

        return $this->successResponse('Addon updated successfully.', new AddonResource($addon->refresh()));
    }

    public function destroy(Addon $addon): JsonResponse
    {
        $addon->delete();

        return $this->successResponse('Addon deleted successfully.');
    }
}
