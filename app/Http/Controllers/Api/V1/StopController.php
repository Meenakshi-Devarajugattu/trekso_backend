<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Stop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class StopController extends Controller
{
    public function index($id): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        $routeStops = RouteStop::query()
            ->with('stop')
            ->where('route_id', $route->id)
            ->orderBy('stop_order')
            ->orderBy('id')
            ->get()
            ->map(fn (RouteStop $routeStop) => $this->formatRouteStop($routeStop))
            ->values();

        return ApiResponse::success('Route stops retrieved successfully.', $routeStops);
    }

    public function store(Request $request, $id): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        if (!$this->hasValidRouteEndpoints($route)) {
            return ApiResponse::error('Validation failed.', 422, [
                'route' => ['Route must have valid starting and destination points.'],
            ]);
        }

        $isBulk = $request->has('stops');
        $rawItems = $isBulk ? $request->input('stops') : [$request->all()];

        if ($isBulk && (!is_array($rawItems) || $rawItems === [] || !array_is_list($rawItems))) {
            return ApiResponse::error('Validation failed.', 422, [
                'stops' => ['Stops must be a non-empty array.'],
            ]);
        }

        $items = [];
        foreach ($rawItems as $item) {
            $items[] = is_array($item) ? $this->normalizeStopItem($item) : $item;
        }

        $existingRouteStops = RouteStop::query()
            ->with('stop')
            ->where('route_id', $route->id)
            ->get();

        $existingStopIds = $existingRouteStops->pluck('stop_id')->map(fn ($value) => (int) $value)->all();
        $existingOrders = $existingRouteStops->pluck('stop_order')->map(fn ($value) => (int) $value)->all();
        $existingNames = $existingRouteStops
            ->map(fn (RouteStop $routeStop) => mb_strtolower(trim((string) $routeStop->stop?->stop_name)))
            ->filter()
            ->values()
            ->all();

        $errors = [];
        $pendingStopIds = [];
        $pendingOrders = [];
        $pendingNames = [];
        $validatedItems = [];

        foreach ($items as $index => $item) {
            $prefix = $isBulk ? "stops.$index." : '';

            if (!is_array($item)) {
                $errors[$isBulk ? "stops.$index" : 'stops'] = ['Stop data must be an object.'];
                continue;
            }

            $validator = Validator::make($item, [
                'stop_id' => ['nullable', 'integer', 'min:1', 'exists:stops,id'],
                'stop_name' => ['required_without:stop_id', 'nullable', 'string', 'max:150'],
                'location' => ['required_without:stop_id', 'nullable', 'string', 'max:255'],
                'stop_order' => ['required', 'integer', 'min:1'],
                'pickup_available' => ['sometimes', 'boolean'],
                'drop_available' => ['sometimes', 'boolean'],
                'arrival_time' => ['sometimes', 'nullable', 'date_format:H:i:s'],
                'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->messages() as $field => $messages) {
                    $errors[$prefix . $field] = $messages;
                }
                continue;
            }

            $data = $validator->validated();
            $order = (int) $data['stop_order'];

            if (in_array($order, $existingOrders, true) || in_array($order, $pendingOrders, true)) {
                $errors[$prefix . 'stop_order'] = ['This stop order is already used in this route.'];
            }

            if (!empty($data['stop_id'])) {
                $stopId = (int) $data['stop_id'];

                if (in_array($stopId, $existingStopIds, true) || in_array($stopId, $pendingStopIds, true)) {
                    $errors[$prefix . 'stop_id'] = ['This stop is already added to this route.'];
                }

                $stop = Stop::find($stopId);
                $name = $stop ? mb_strtolower(trim((string) $stop->stop_name)) : '';

                if ($name !== '' && (in_array($name, $existingNames, true) || in_array($name, $pendingNames, true))) {
                    $errors[$prefix . 'stop_name'] = ['A stop with this name already exists on this route.'];
                }

                $pendingStopIds[] = $stopId;
                if ($name !== '') {
                    $pendingNames[] = $name;
                }
            } else {
                $name = mb_strtolower(trim((string) $data['stop_name']));

                if (in_array($name, $existingNames, true) || in_array($name, $pendingNames, true)) {
                    $errors[$prefix . 'stop_name'] = ['A stop with this name already exists on this route.'];
                }

                $pendingNames[] = $name;

                $existingStop = Stop::query()
                    ->whereRaw('LOWER(stop_name) = ?', [$name])
                    ->first();

                if ($existingStop) {
                    $existingStopId = (int) $existingStop->id;

                    if (
                        in_array($existingStopId, $existingStopIds, true) ||
                        in_array($existingStopId, $pendingStopIds, true)
                    ) {
                        $errors[$prefix . 'stop_name'] = ['This stop is already added to this route.'];
                    }

                    $pendingStopIds[] = $existingStopId;
                }
            }

            $pendingOrders[] = $order;
            $validatedItems[] = $data;
        }

        if ($errors !== []) {
            return ApiResponse::error('Validation failed.', 422, $errors);
        }

        $createdRouteStops = DB::transaction(function () use ($route, $validatedItems) {
            $created = [];

            foreach ($validatedItems as $data) {
                if (!empty($data['stop_id'])) {
                    $stop = Stop::findOrFail((int) $data['stop_id']);
                } else {
                    $name = trim((string) $data['stop_name']);
                    $lowerName = mb_strtolower($name);

                    $stop = Stop::query()
                        ->whereRaw('LOWER(stop_name) = ?', [$lowerName])
                        ->first();

                    if (!$stop) {
                        $stop = Stop::create([
                            'stop_name' => $name,
                            'location' => $data['location'],
                            'latitude' => $data['latitude'] ?? null,
                            'longitude' => $data['longitude'] ?? null,
                        ]);
                    } else {
                        $stopUpdates = [];

                        if (!$stop->location && !empty($data['location'])) {
                            $stopUpdates['location'] = $data['location'];
                        }

                        if ($stop->latitude === null && array_key_exists('latitude', $data)) {
                            $stopUpdates['latitude'] = $data['latitude'];
                        }

                        if ($stop->longitude === null && array_key_exists('longitude', $data)) {
                            $stopUpdates['longitude'] = $data['longitude'];
                        }

                        if ($stopUpdates !== []) {
                            $stop->fill($stopUpdates)->save();
                        }
                    }
                }

                $routeStop = RouteStop::create([
                    'route_id' => $route->id,
                    'stop_id' => $stop->id,
                    'stop_order' => (int) $data['stop_order'],
                    'pickup_available' => array_key_exists('pickup_available', $data)
                        ? (bool) $data['pickup_available']
                        : true,
                    'drop_available' => array_key_exists('drop_available', $data)
                        ? (bool) $data['drop_available']
                        : true,
                    'arrival_time' => $data['arrival_time'] ?? null,
                ]);

                $routeStop->setRelation('stop', $stop);
                $created[] = $routeStop;
            }

            return $created;
        });

        $formatted = array_map(
            fn (RouteStop $routeStop) => $this->formatRouteStop($routeStop),
            $createdRouteStops
        );

        return ApiResponse::success(
            $isBulk ? 'Stops added to route successfully.' : 'Route stop added successfully.',
            $isBulk ? $formatted : $formatted[0],
            201
        );
    }

    public function update(Request $request, $id, $stopId): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        $routeStop = $this->findRouteStop($route, $stopId);

        if (!$routeStop) {
            return ApiResponse::error('Stop not found on this route.', 404);
        }

        $data = $this->normalizeStopItem($request->all());

        $validator = Validator::make($data, [
            'stop_name' => ['sometimes', 'required', 'string', 'max:150'],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'stop_order' => ['sometimes', 'required', 'integer', 'min:1'],
            'pickup_available' => ['sometimes', 'boolean'],
            'drop_available' => ['sometimes', 'boolean'],
            'arrival_time' => ['sometimes', 'nullable', 'date_format:H:i:s'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        if ($validated === []) {
            return ApiResponse::error('Validation failed.', 422, [
                'fields' => ['At least one route stop field is required.'],
            ]);
        }

        if (array_key_exists('stop_name', $validated)) {
            $newName = mb_strtolower(trim((string) $validated['stop_name']));
            $otherStops = RouteStop::query()
                ->with('stop')
                ->where('route_id', $route->id)
                ->where('id', '!=', $routeStop->id)
                ->get();

            foreach ($otherStops as $otherStop) {
                $otherName = mb_strtolower(trim((string) $otherStop->stop?->stop_name));

                if ($otherName !== '' && $otherName === $newName) {
                    return ApiResponse::error('Validation failed.', 422, [
                        'stop_name' => ['A stop with this name already exists on this route.'],
                    ]);
                }
            }
        }

        $routeStopCount = RouteStop::where('route_id', $route->id)->count();

        if (array_key_exists('stop_order', $validated)) {
            $newOrder = (int) $validated['stop_order'];

            if ($newOrder > $routeStopCount) {
                return ApiResponse::error('Validation failed.', 422, [
                    'stop_order' => ["Stop order must be between 1 and {$routeStopCount}."],
                ]);
            }
        }

        DB::transaction(function () use ($route, $routeStop, $validated) {
            $stop = $routeStop->stop;

            if ($stop && array_intersect(array_keys($validated), [
                'stop_name',
                'location',
                'latitude',
                'longitude',
            ]) !== []) {
                $stopUpdates = [];

                foreach (['stop_name', 'location', 'latitude', 'longitude'] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $stopUpdates[$field] = $validated[$field];
                    }
                }

                $stop->fill($stopUpdates)->save();
            }

            foreach (['pickup_available', 'drop_available', 'arrival_time'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $routeStop->{$field} = $validated[$field];
                }
            }

            if (array_key_exists('stop_order', $validated)) {
                $newOrder = (int) $validated['stop_order'];

                if ($newOrder !== (int) $routeStop->stop_order) {
                    $routeStop->save();
                    $this->renumberRouteStops($route->id, $routeStop->id, $newOrder);

                    return;
                }
            }

            $routeStop->save();
        });

        $routeStop->refresh()->load('stop');

        return ApiResponse::success('Route stop updated successfully.', $this->formatRouteStop($routeStop));
    }

    public function destroy($id, $stopId): JsonResponse
    {
        $route = $this->findRoute($id);

        if (!$route) {
            return ApiResponse::error('Route not found.', 404);
        }

        $routeStop = $this->findRouteStop($route, $stopId);

        if (!$routeStop) {
            return ApiResponse::error('Stop not found on this route.', 404);
        }

        DB::transaction(function () use ($route, $routeStop) {
            $routeStop->delete();
            $this->renumberRouteStops($route->id);
        });

        return ApiResponse::success('Stop removed from route successfully.', null);
    }

    private function findRoute($id): ?Route
    {
        if (!is_numeric($id) || (int) $id < 1) {
            return null;
        }

        return Route::find((int) $id);
    }

    private function findRouteStop(Route $route, $stopId): ?RouteStop
    {
        if (!is_numeric($stopId) || (int) $stopId < 1) {
            return null;
        }

        return RouteStop::query()
            ->with('stop')
            ->where('route_id', $route->id)
            ->where('stop_id', (int) $stopId)
            ->first();
    }

    private function hasValidRouteEndpoints(Route $route): bool
    {
        $start = trim((string) $route->start_location);
        $end = trim((string) $route->end_location);

        return $start !== ''
            && $end !== ''
            && mb_strtolower($start) !== mb_strtolower($end);
    }

    private function normalizeStopItem(array $item): array
    {
        $aliases = [
            'name' => 'stop_name',
            'address' => 'location',
            'sequence' => 'stop_order',
            'order' => 'stop_order',
            'pickup_point_available' => 'pickup_available',
            'drop_point_available' => 'drop_available',
        ];

        foreach ($aliases as $alias => $target) {
            if (!array_key_exists($target, $item) && array_key_exists($alias, $item)) {
                $item[$target] = $item[$alias];
            }
        }

        foreach (['stop_name', 'location', 'arrival_time'] as $field) {
            if (isset($item[$field]) && is_string($item[$field])) {
                $item[$field] = trim($item[$field]);
            }
        }

        foreach (['pickup_available', 'drop_available'] as $field) {
            if (array_key_exists($field, $item) && is_string($item[$field])) {
                $normalized = strtolower(trim($item[$field]));

                if (in_array($normalized, ['yes', 'true', '1'], true)) {
                    $item[$field] = true;
                } elseif (in_array($normalized, ['no', 'false', '0'], true)) {
                    $item[$field] = false;
                }
            }
        }

        return $item;
    }

    private function renumberRouteStops(
        int $routeId,
        ?int $movingRouteStopId = null,
        ?int $newOrder = null
    ): void {
        $routeStops = RouteStop::query()
            ->where('route_id', $routeId)
            ->orderBy('stop_order')
            ->orderBy('id')
            ->get()
            ->all();

        if ($movingRouteStopId !== null) {
            $moving = null;
            $remaining = [];

            foreach ($routeStops as $routeStop) {
                if ((int) $routeStop->id === $movingRouteStopId) {
                    $moving = $routeStop;
                } else {
                    $remaining[] = $routeStop;
                }
            }

            if ($moving) {
                $position = max(0, min(((int) $newOrder) - 1, count($remaining)));
                array_splice($remaining, $position, 0, [$moving]);
                $routeStops = $remaining;
            }
        }

        foreach ($routeStops as $routeStop) {
            $routeStop->stop_order = -100000 - (int) $routeStop->id;
            $routeStop->save();
        }

        foreach ($routeStops as $index => $routeStop) {
            $routeStop->stop_order = $index + 1;
            $routeStop->save();
        }
    }

    private function formatRouteStop(RouteStop $routeStop): array
    {
        $stop = $routeStop->stop;

        return [
            'route_stop_id' => $routeStop->id,
            'route_id' => $routeStop->route_id,
            'stop_id' => $routeStop->stop_id,
            'stop_name' => $stop?->stop_name,
            'location' => $stop?->location,
            'latitude' => $stop?->latitude,
            'longitude' => $stop?->longitude,
            'stop_order' => (int) $routeStop->stop_order,
            'pickup_available' => (bool) $routeStop->pickup_available,
            'drop_available' => (bool) $routeStop->drop_available,
            'arrival_time' => $routeStop->arrival_time,
        ];
    }
}
