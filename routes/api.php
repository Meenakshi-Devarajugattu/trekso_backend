<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\ApiResponse;

Route::get('/health', function () {
    return ApiResponse::success(
        'Employee Bus Management System API is running',
        ['status' => 'running']
    );
});

Route::get('/user', function (Request $request) {
    return ApiResponse::success(
        'Authenticated user retrieved successfully.',
        $request->user()->only(['id', 'name', 'email', 'phone'])
    );
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::get('/employees/{id}', [EmployeeController::class, 'show']);
    Route::post('/employees', [EmployeeController::class, 'store']);

    Route::get('/buses', [BusController::class, 'index']);
    Route::get('/buses/{id}', [BusController::class, 'show']);

    Route::get('/trips', [TripController::class, 'index']);
});