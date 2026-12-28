<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use Illuminate\Http\JsonResponse;

class BusController extends Controller
{
    public function index(): JsonResponse
    {
        $buses = Bus::query()
            ->select(['id', 'bus_number', 'registration_number', 'bus_model', 'seating_capacity', 'bus_status'])
            ->get();

        return ApiResponse::success('Buses retrieved successfully.', $buses);
    }

    public function show(int $id): JsonResponse
    {
        $bus = Bus::query()
            ->select(['id', 'bus_number', 'registration_number', 'bus_model', 'seating_capacity', 'bus_status'])
            ->find($id);

        if (!$bus) {
            return ApiResponse::error('Bus not found.', 404);
        }

        return ApiResponse::success('Bus details retrieved successfully.', $bus);
    }
}