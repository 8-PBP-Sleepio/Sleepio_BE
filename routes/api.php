<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Bookings\BookingController;
use App\Http\Controllers\Api\Catalog\AddonController;
use App\Http\Controllers\Api\Catalog\FacilityController;
use App\Http\Controllers\Api\Catalog\RoomTypeController;
use App\Http\Controllers\Api\Hotels\HotelController;
use App\Http\Controllers\Api\Notifications\NotificationController;
use App\Http\Controllers\Api\Payments\PaymentController;
use App\Http\Controllers\Api\Profile\ProfileController;
use App\Http\Controllers\Api\Reviews\ReviewController;
use App\Http\Controllers\Api\Rooms\RoomController;
use App\Http\Controllers\Api\Uploads\UploadController;
use App\Http\Controllers\Api\Wishlists\WishlistController;
use Illuminate\Support\Facades\Route;

Route::post('auth/register', [AuthController::class, 'register']);
Route::post('auth/login', [AuthController::class, 'login']);
Route::post('auth/google', [AuthController::class, 'google']);

$publicCatalogRoutes = function (): void {
    Route::apiResource('hotels', HotelController::class)->only(['index', 'show']);
    Route::get('hotels/{hotel}/room-types', [RoomController::class, 'getRoomTypesByHotel'])->name('hotels.room-types.index');
    Route::get('hotels/{hotel}/rooms', [RoomController::class, 'hotelIndex'])->name('hotels.rooms.index');
    Route::get('hotels/{hotel}/rooms/{room}', [RoomController::class, 'hotelShow'])->name('hotels.rooms.show');
    Route::apiResource('rooms', RoomController::class)->only(['index', 'show']);
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'show']);
    Route::apiResource('room-types', RoomTypeController::class)->only(['index', 'show']);
    Route::apiResource('facilities', FacilityController::class)->only(['index', 'show']);
    Route::apiResource('addons', AddonController::class)->only(['index', 'show']);
};

$publicCatalogRoutes();

Route::get('receipts/{bookingCode}', [BookingController::class, 'publicReceipt'])
    ->name('bookings.public-receipt');

Route::prefix('v1')->as('v1.')->group($publicCatalogRoutes);

$customerRoutes = function (): void {
    Route::get('my-bookings', [BookingController::class, 'index']);

    Route::get('history', [WishlistController::class, 'index']);
    Route::get('wishlist', [WishlistController::class, 'index']);
    Route::post('wishlist', [WishlistController::class, 'store']);
    Route::post('wishlist/toggle', [WishlistController::class, 'toggle']);
    Route::delete('wishlist', [WishlistController::class, 'destroy']);
    Route::delete('wishlist/{hotel}', [WishlistController::class, 'destroy']);
};

Route::middleware('auth:sanctum')->group(function () use ($customerRoutes): void {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);
    Route::patch('profile', [ProfileController::class, 'update']);
    Route::post('profile/photo', [ProfileController::class, 'updatePhoto']);

    Route::post('uploads/images', [UploadController::class, 'image']);

    $customerRoutes();

    Route::apiResource('hotels', HotelController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('rooms', RoomController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('room-types', RoomTypeController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('facilities', FacilityController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('addons', AddonController::class)->only(['store', 'update', 'destroy']);

    Route::get('bookings/{booking}/receipt', [BookingController::class, 'receipt'])
        ->name('bookings.receipt');
    Route::delete('bookings/{booking}/addons/{addon}', [BookingController::class, 'destroyAddon'])
        ->name('bookings.addons.destroy');
    Route::apiResource('bookings', BookingController::class);
    Route::apiResource('payments', PaymentController::class);
    Route::post('reviews/{review}/like', [ReviewController::class, 'like']);
    Route::post('reviews/{review}/comments', [ReviewController::class, 'comment']);
    Route::apiResource('reviews', ReviewController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('notifications', NotificationController::class);
});

Route::prefix('v1')->as('v1.')->middleware('auth:sanctum')->group(function () use ($customerRoutes): void {
    $customerRoutes();

    Route::post('reviews/{review}/like', [ReviewController::class, 'like']);
    Route::post('reviews/{review}/comments', [ReviewController::class, 'comment']);
    Route::apiResource('reviews', ReviewController::class)->only(['store', 'update', 'destroy']);
});
