<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Route;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RouteController extends Controller
{
    private const ALLOWED_STATUSES = ['active', 'inactive'];

    public function index(Request $request): JsonResponse
    {
        $query = Route::query()
            ->withCount(['stops', 'trips'])
            ->orderBy('id');

        if ($request->filled('status')) {
            $status = strtolower(trim((string) $request->query('status')));

            if (in_array($status, self::ALLOWED_STATUSES, true)) {
                $query->where('route_status', ucfirst($status));
            }
        }

        $routes = $query->get()
            ->map(fn (Route $route) => $this->formatRoute($route))
            ->values();

        return ApiResponse::success('Routes retrieved successfully.', $routes);
    }

    public function show($id): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        return ApiResponse::success('Route details retrieved successfully.', $this->formatRoute($route));
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'route_name' => ['required', 'string', 'max:150', Rule::unique('routes', 'route_name')],
            'route_code' => ['required', 'string', 'max:50', Rule::unique('routes', 'route_code')],
            'start_location' => ['required', 'string', 'max:150'],
            'end_location' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'total_distance' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'estimated_duration' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'status' => ['sometimes', 'required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        $validator->after(function ($validator) use ($request) {
            $start = $request->input('start_location');
            $end = $request->input('end_location');

            if (
                is_string($start) &&
                is_string($end) &&
                trim($start) !== '' &&
                trim($end) !== '' &&
                mb_strtolower(trim($start)) === mb_strtolower(trim($end))
            ) {
                $validator->errors()->add('end_location', 'Destination must be different from starting point.');
            }
        });

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        $route = Route::create([
            'route_name' => $validated['route_name'],
            'route_code' => $validated['route_code'],
            'start_location' => $validated['start_location'],
            'end_location' => $validated['end_location'],
            'description' => $validated['description'] ?? null,
            'total_distance' => $validated['total_distance'] ?? null,
            'estimated_duration' => $validated['estimated_duration'] ?? null,
            'route_status' => ucfirst($validated['status'] ?? 'active'),
        ]);

        $route->loadCount(['stops', 'trips']);

        return ApiResponse::success('Route created successfully.', $this->formatRoute($route), 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'route_name' => [
                'sometimes',
                'required',
                'string',
                'max:150',
                Rule::unique('routes', 'route_name')->ignore($route->id),
            ],
            'route_code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('routes', 'route_code')->ignore($route->id),
            ],
            'start_location' => ['sometimes', 'required', 'string', 'max:150'],
            'end_location' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'total_distance' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'estimated_duration' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10080'],
            'status' => ['sometimes', 'required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        $validator->after(function ($validator) use ($request, $route) {
            $start = $request->exists('start_location')
                ? $request->input('start_location')
                : $route->start_location;
            $end = $request->exists('end_location')
                ? $request->input('end_location')
                : $route->end_location;

            if (
                is_string($start) &&
                is_string($end) &&
                trim($start) !== '' &&
                trim($end) !== '' &&
                mb_strtolower(trim($start)) === mb_strtolower(trim($end))
            ) {
                $validator->errors()->add('end_location', 'Destination must be different from starting point.');
            }
        });

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        if ($validated === []) {
            return ApiResponse::error('Validation failed.', 422, [
                'fields' => ['At least one permitted route field is required.'],
            ]);
        }

        $updates = [];

        foreach (['route_name', 'route_code', 'start_location', 'end_location', 'description'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = $validated[$field];
            }
        }

        if (array_key_exists('total_distance', $validated)) {
            $updates['total_distance'] = $validated['total_distance'];
        }

        if (array_key_exists('estimated_duration', $validated)) {
            $updates['estimated_duration'] = $validated['estimated_duration'];
        }

        if (array_key_exists('status', $validated)) {
            $updates['route_status'] = ucfirst($validated['status']);
        }

        $route->fill($updates)->save();
        $route->loadCount(['stops', 'trips']);

        return ApiResponse::success('Route updated successfully.', $this->formatRoute($route));
    }

    public function updateStatus(Request $request, $id): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'status' => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $route->route_status = ucfirst($validator->validated()['status']);
        $route->save();
        $route->loadCount(['stops', 'trips']);

        return ApiResponse::success('Route status updated successfully.', $this->formatRoute($route));
    }

    private function findRoute($id): ?Route
    {
        if (!is_numeric($id) || (int) $id < 1) {
            return null;
        }

        return Route::withCount(['stops', 'trips'])->find((int) $id);
    }

    private function normalizeInput(Request $request): void
    {
        $input = $request->all();

        if (!array_key_exists('start_location', $input) && array_key_exists('starting_point', $input)) {
            $input['start_location'] = $input['starting_point'];
        }

        if (!array_key_exists('end_location', $input) && array_key_exists('destination', $input)) {
            $input['end_location'] = $input['destination'];
        }

        if (!array_key_exists('status', $input) && array_key_exists('route_status', $input)) {
            $input['status'] = $input['route_status'];
        }

        foreach (['route_name', 'route_code', 'start_location', 'end_location', 'description'] as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
            }
        }

        if (isset($input['route_code']) && is_string($input['route_code'])) {
            $input['route_code'] = strtoupper($input['route_code']);
        }

        if (isset($input['status']) && is_string($input['status'])) {
            $input['status'] = strtolower(trim($input['status']));
        }

        $request->merge($input);
    }

    private function formatRoute(Route $route): array
    {
        return [
            'id' => $route->id,
            'route_code' => $route->route_code,
            'route_name' => $route->route_name,
            'description' => $route->description,
            'start_location' => $route->start_location,
            'end_location' => $route->end_location,
            'starting_point' => $route->start_location,
            'destination' => $route->end_location,
            'total_distance' => $route->total_distance,
            'estimated_duration' => $route->estimated_duration,
            'status' => strtolower((string) $route->route_status),
            'route_status' => $route->route_status,
            'stops_count' => $route->stops_count !== null ? (int) $route->stops_count : null,
            'trips_count' => $route->trips_count !== null ? (int) $route->trips_count : null,
        ];
    }
}
