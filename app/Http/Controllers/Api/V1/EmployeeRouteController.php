<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Route;
use Illuminate\Http\JsonResponse;

class EmployeeRouteController extends Controller
{
    /**
     * List active routes with their stops in travel sequence for employees.
     */
    public function index(): JsonResponse
    {
        $routes = Route::query()
            ->whereRaw('LOWER(route_status) = ?', ['active'])
            ->with([
                'routeStops' => function ($query) {
                    $query->with('stop')
                        ->orderBy('stop_order')
                        ->orderBy('id');
                },
            ])
            ->orderBy('id')
            ->get()
            ->map(function (Route $route) {
                $stops = $route->routeStops
                    ->filter(fn ($routeStop) => $routeStop->stop !== null)
                    ->map(function ($routeStop) {
                        return [
                            'stop_name' => $routeStop->stop->stop_name,
                            'stop_order' => (int) $routeStop->stop_order,
                            'is_pickup_point' => (bool) $routeStop->pickup_available,
                            'is_drop_point' => (bool) $routeStop->drop_available,
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'id' => $route->id,
                    'route_name' => $route->route_name,
                    'route_code' => $route->route_code,
                    'start_location' => $route->start_location,
                    'end_location' => $route->end_location,
                    'starting_point' => $route->start_location,
                    'destination' => $route->end_location,
                    'status' => strtolower((string) $route->route_status),
                    'stops' => $stops,
                ];
            })
            ->values();

        return ApiResponse::success('Available routes fetched successfully', $routes);
    }
}
