<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;

class TripController extends Controller
{
    public function index(): JsonResponse
    {
        $trips = Trip::query()
            ->select([
                'id',
                'bus_id',
                'driver_id',
                'route_id',
                'trip_date',
                'departure_time',
                'arrival_time',
                'trip_status',
            ])
            ->get();

        return ApiResponse::success('Trips retrieved successfully.', $trips);
    }
}