<?php

use App\Http\Controllers\Api\V1\ApiResponse;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeProfileController;
use App\Http\Controllers\Api\V1\EmployeeRouteController;
use App\Http\Controllers\Api\V1\RouteController;
use App\Http\Controllers\Api\V1\StopController;
use App\Http\Controllers\Api\V1\TripController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

    // Public routes
    Route::post('/login', [AuthController::class, 'login']);

    // Authenticated routes
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::get('/profile', function (Request $request) {
            $user = $request->user()->load('roles:id,name');

            return ApiResponse::success('Profile retrieved successfully.', [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'roles' => $user->roles->pluck('name')->values(),
            ]);
        });

        // Employee routes
        Route::middleware('role:employee')->group(function () {
            Route::get('/employee/dashboard', function () {
                return ApiResponse::success('Employee access granted.', null);
            });

            Route::get('/employee/profile', [EmployeeProfileController::class, 'show']);
            Route::put('/employee/profile', [EmployeeProfileController::class, 'update']);
            Route::get('/employee/routes', [EmployeeRouteController::class, 'index']);
        });

        // Driver routes
        Route::middleware('role:driver')->group(function () {
            Route::get('/driver/dashboard', function () {
                return ApiResponse::success('Driver access granted.', null);
            });
        });

        // Admin routes
        Route::middleware('role:admin')->group(function () {
            Route::get('/admin/dashboard', function () {
                return ApiResponse::success('Administrator access granted.', null);
            });

            Route::get('/admin/employees', [EmployeeController::class, 'index']);
            Route::get('/admin/employees/{id}', [EmployeeController::class, 'show']);
            Route::post('/admin/employees', [EmployeeController::class, 'store']);
            Route::get('/admin/buses', [BusController::class, 'index']);
            Route::post('/admin/buses', [BusController::class, 'store']);
            Route::post('/admin/buses/{id}/assign-driver', [BusController::class, 'assignDriver']);
            Route::delete('/admin/buses/{id}/assign-driver', [BusController::class, 'removeDriverAssignment']);
            Route::get('/admin/buses/{id}', [BusController::class, 'show']);
            Route::put('/admin/buses/{id}', [BusController::class, 'update']);
            Route::delete('/admin/buses/{id}', [BusController::class, 'destroy']);
            Route::get('/admin/drivers', [DriverController::class, 'index']);
            Route::post('/admin/drivers', [DriverController::class, 'store']);
            Route::get('/admin/drivers/{id}', [DriverController::class, 'show']);
            Route::put('/admin/drivers/{id}', [DriverController::class, 'update']);
            Route::delete('/admin/drivers/{id}', [DriverController::class, 'destroy']);
            Route::get('/admin/routes', [RouteController::class, 'index']);
            Route::post('/admin/routes', [RouteController::class, 'store']);
            Route::get('/admin/routes/{id}', [RouteController::class, 'show']);
            Route::put('/admin/routes/{id}', [RouteController::class, 'update']);
            Route::patch('/admin/routes/{id}/status', [RouteController::class, 'updateStatus']);
            Route::get('/admin/routes/{id}/stops', [StopController::class, 'index']);
            Route::post('/admin/routes/{id}/stops', [StopController::class, 'store']);
            Route::put('/admin/routes/{id}/stops/{stopId}', [StopController::class, 'update']);
            Route::delete('/admin/routes/{id}/stops/{stopId}', [StopController::class, 'destroy']);
            Route::get('/admin/trips', [TripController::class, 'index']);

            // Existing Day 08 endpoints preserved under admin access
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::get('/employees/{id}', [EmployeeController::class, 'show']);
            Route::post('/employees', [EmployeeController::class, 'store']);
            Route::get('/buses', [BusController::class, 'index']);
            Route::get('/buses/{id}', [BusController::class, 'show']);
            Route::get('/trips', [TripController::class, 'index']);
        });
    });
});
