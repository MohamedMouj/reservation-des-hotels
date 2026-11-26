<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AdminAnalyticsController;
use App\Http\Controllers\Api\AdminReservationController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AvisController;
use App\Http\Controllers\Api\HotelController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PhotoGalleryController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\VilleController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');



Route::get('/hotels', [HotelController::class, 'index']);
Route::get('/hotels/{id}', [HotelController::class, 'getHotelById']);
Route::get('/villes', [VilleController::class, 'index']);
Route::get('/villes/{ville:slug}', [VilleController::class, 'show']);
Route::get('/rooms/availability', [RoomController::class, 'availability']);
Route::get('/hotels/{hotel}/rooms', [RoomController::class, 'index']);
Route::get('/hotels/{hotel}/avis', [AvisController::class, 'index']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/reservations', [ReservationController::class, 'index']);
    Route::post('/reservations', [ReservationController::class, 'store']);
    Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel']);
    Route::post('/hotels/{hotel}/avis', [AvisController::class, 'store']);
});

Route::middleware(['auth:sanctum', 'role:client'])->post(
    '/payments/{payment}/process',
    [PaymentController::class, 'process']
);
Route::middleware(['auth:sanctum', 'role:client,gerant'])->post(
    '/payments/{payment}/refund',
    [PaymentController::class, 'refund']
);

Route::middleware(['auth:sanctum', 'role:gerant'])->prefix('gerant')->group(function () {
    Route::get('/hotels', [HotelController::class, 'indexAdmin']);
    Route::get('/hotels/{id}', [HotelController::class, 'getHotelByIdAdmin']);
    Route::post('/hotels', [HotelController::class, 'store']);
    Route::put('/hotels/{id}', [HotelController::class, 'update']);
    Route::delete('/hotels/{id}', [HotelController::class, 'destroy']);
    Route::post('/hotels/{hotel}/photos', [PhotoGalleryController::class, 'uploadHotel']);
    Route::delete('/hotels/{hotel}/photos/{photo}', [PhotoGalleryController::class, 'deleteHotel']);
    Route::patch('/hotels/{hotel}/photos/{photo}/cover', [PhotoGalleryController::class, 'setHotelCover']);
    Route::patch('/hotels/{hotel}/photos/order', [PhotoGalleryController::class, 'reorderHotel']);
    Route::post('/hotels/{hotel}/rooms', [RoomController::class, 'store']);
    Route::put('/hotels/{hotel}/rooms/{room}', [RoomController::class, 'update']);
    Route::delete('/hotels/{hotel}/rooms/{room}', [RoomController::class, 'destroy']);
    Route::post('/hotels/{hotel}/rooms/{room}/photos', [PhotoGalleryController::class, 'uploadRoom']);
    Route::delete('/hotels/{hotel}/rooms/{room}/photos/{photo}', [PhotoGalleryController::class, 'deleteRoom']);
    Route::patch('/hotels/{hotel}/rooms/{room}/photos/{photo}/cover', [PhotoGalleryController::class, 'setRoomCover']);
    Route::patch('/hotels/{hotel}/rooms/{room}/photos/order', [PhotoGalleryController::class, 'reorderRoom']);
    Route::get('/reservations', [AdminReservationController::class, 'index']);
    Route::patch('/reservations/{reservation}', [AdminReservationController::class, 'update']);
});

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    Route::delete('/users/{user}', [AdminUserController::class, 'supprimer']);
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::put('/users/{user}', [AdminUserController::class, 'update']);
    Route::post('/users/{user}/promote', [AdminUserController::class, 'promote']);
    Route::post('/users/{user}/demote', [AdminUserController::class, 'demote']);
    Route::get('/analytics', [AdminAnalyticsController::class, 'index']);
});

// Authentication routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::middleware('auth:sanctum')->post('/logout', [AuthController::class, 'logout']);