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
use Illuminate\Support\Facades\Route;

Route::post('auth/register', [AuthController::class, 'register']);
Route::post('auth/login', [AuthController::class, 'login']);
Route::post('auth/google', [AuthController::class, 'google']);

    Route::apiResource('hotels', HotelController::class)->only(['index', 'show']);
    Route::get('hotels/{hotel}/rooms', [RoomController::class, 'hotelIndex']);
    Route::get('hotels/{hotel}/rooms/{room}', [RoomController::class, 'hotelShow']);
    Route::apiResource('rooms', RoomController::class)->only(['index', 'show']);
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'show']);
    Route::apiResource('room-types', RoomTypeController::class)->only(['index', 'show']);
    Route::apiResource('facilities', FacilityController::class)->only(['index', 'show']);
    Route::apiResource('addons', AddonController::class)->only(['index', 'show']);

Route::apiResource('hotels', HotelController::class)->only(['index', 'show']);
Route::apiResource('rooms', RoomController::class)->only(['index', 'show']);
Route::apiResource('reviews', ReviewController::class)->only(['index', 'show']);
Route::apiResource('room-types', RoomTypeController::class)->only(['index', 'show']);
Route::apiResource('facilities', FacilityController::class)->only(['index', 'show']);
Route::apiResource('addons', AddonController::class)->only(['index', 'show']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);
    Route::patch('profile', [ProfileController::class, 'update']);
    Route::post('profile/photo', [ProfileController::class, 'updatePhoto']);

    Route::post('uploads/images', [UploadController::class, 'image']);

    Route::apiResource('hotels', HotelController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('rooms', RoomController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('room-types', RoomTypeController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('facilities', FacilityController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('addons', AddonController::class)->only(['store', 'update', 'destroy']);

    Route::get('bookings/{booking}/receipt', [BookingController::class, 'receipt'])
        ->name('bookings.receipt');
    Route::apiResource('bookings', BookingController::class);
    Route::apiResource('payments', PaymentController::class);
    Route::apiResource('reviews', ReviewController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('notifications', NotificationController::class);
});