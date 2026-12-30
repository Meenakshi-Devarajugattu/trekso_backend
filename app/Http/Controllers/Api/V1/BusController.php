<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Bus;
use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BusController extends Controller
{
    private const ALLOWED_STATUSES = ['active', 'inactive', 'maintenance'];

    public function index(Request $request): JsonResponse
    {
        $query = Bus::query()
            ->with(['driver.user'])
            ->orderBy('id');

        if ($request->filled('status')) {
            $status = ucfirst(strtolower(trim((string) $request->query('status'))));

            if (in_array($status, ['Active', 'Inactive', 'Maintenance'], true)) {
                $query->where('bus_status', $status);
            }
        }

        $buses = $query->get()
            ->map(fn (Bus $bus) => $this->formatBus($bus))
            ->values();

        return ApiResponse::success('Buses retrieved successfully.', $buses);
    }

    public function show(int $id): JsonResponse
    {
        $bus = Bus::query()
            ->with(['driver.user'])
            ->find($id);

        if (!$bus) {
            return ApiResponse::error('Bus not found.', 404);
        }

        return ApiResponse::success('Bus details retrieved successfully.', $this->formatBus($bus));
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'bus_number' => ['nullable', 'string', 'max:50', Rule::unique('buses', 'bus_number')],
            'registration_number' => ['required', 'string', 'max:50', Rule::unique('buses', 'registration_number')],
            'bus_model' => ['nullable', 'string', 'max:100'],
            'capacity' => ['required', 'integer', 'min:1', 'max:100'],
            'status' => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        $bus = Bus::create([
            'bus_number' => $validated['bus_number'] ?? $this->generateBusNumber(),
            'registration_number' => $validated['registration_number'],
            'bus_model' => $validated['bus_model'] ?? 'Not specified',
            'seating_capacity' => $validated['capacity'],
            'bus_status' => ucfirst($validated['status']),
        ]);

        $bus->load(['driver.user']);

        return ApiResponse::success('Bus registered successfully.', $this->formatBus($bus), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $bus = Bus::find($id);

        if (!$bus) {
            return ApiResponse::error('Bus not found.', 404);
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'registration_number' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('buses', 'registration_number')->ignore($bus->id),
            ],
            'capacity' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        if ($validated === []) {
            return ApiResponse::error('Validation failed.', 422, [
                'fields' => ['At least one of registration_number, capacity or status is required.'],
            ]);
        }

        $updates = [];

        if (array_key_exists('registration_number', $validated)) {
            $updates['registration_number'] = $validated['registration_number'];
        }

        if (array_key_exists('capacity', $validated)) {
            $updates['seating_capacity'] = $validated['capacity'];
        }

        if (array_key_exists('status', $validated)) {
            $updates['bus_status'] = ucfirst($validated['status']);
        }

        $bus->fill($updates)->save();
        $bus->load(['driver.user']);

        return ApiResponse::success('Bus updated successfully.', $this->formatBus($bus));
    }

    public function destroy(int $id): JsonResponse
    {
        $bus = Bus::find($id);

        if (!$bus) {
            return ApiResponse::error('Bus not found.', 404);
        }

        if ($bus->trips()->exists()) {
            return ApiResponse::error(
                'Bus cannot be deleted because it is associated with existing trips. Update its status to Inactive instead.',
                409
            );
        }

        DB::transaction(function () use ($bus) {
            $driver = $bus->driver;

            $bus->delete();

            if ($driver && strtolower($driver->availability_status) === 'assigned') {
                $driver->availability_status = 'Available';
                $driver->save();
            }
        });

        return ApiResponse::success('Bus deleted successfully.', null);
    }

    public function assignDriver(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'driver_id' => ['required', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        return DB::transaction(function () use ($id, $validated) {
            $bus = Bus::with('driver')->lockForUpdate()->find($id);

            if (!$bus) {
                return ApiResponse::error('Bus not found.', 404);
            }

            if (strtolower($bus->bus_status) !== 'active') {
                return ApiResponse::error(
                    'Only active buses can receive a driver assignment.',
                    409
                );
            }

            $driver = Driver::with('user')->lockForUpdate()->find($validated['driver_id']);

            if (!$driver) {
                return ApiResponse::error('Driver not found.', 404);
            }

            if ($bus->driver_id === $driver->id) {
                return ApiResponse::error(
                    'Selected driver is already assigned to this bus.',
                    409
                );
            }

            $assignedElsewhere = Bus::where('driver_id', $driver->id)
                ->where('id', '!=', $bus->id)
                ->exists();

            if ($assignedElsewhere) {
                return ApiResponse::error(
                    'Selected driver is already assigned to another bus.',
                    409
                );
            }

            if (strtolower($driver->availability_status) !== 'available') {
                return ApiResponse::error(
                    'Selected driver is not available for assignment.',
                    409
                );
            }

            $previousDriver = $bus->driver;

            $bus->driver_id = $driver->id;
            $bus->save();

            if ($previousDriver && strtolower($previousDriver->availability_status) === 'assigned') {
                $previousDriver->availability_status = 'Available';
                $previousDriver->save();
            }

            $driver->availability_status = 'Assigned';
            $driver->save();

            $bus->load('driver.user');

            return ApiResponse::success('Driver assigned successfully.', [
                'bus_id' => $bus->id,
                'bus_number' => $bus->bus_number,
                'registration_number' => $bus->registration_number,
                'bus_status' => strtolower($bus->bus_status),
                'driver_id' => $driver->id,
                'driver_name' => $driver->user?->name,
                'driver_status' => strtolower($driver->availability_status),
            ]);
        });
    }

    public function removeDriverAssignment(int $id): JsonResponse
    {
        return DB::transaction(function () use ($id) {
            $bus = Bus::with('driver')->lockForUpdate()->find($id);

            if (!$bus) {
                return ApiResponse::error('Bus not found.', 404);
            }

            if (!$bus->driver_id) {
                return ApiResponse::error(
                    'No driver is currently assigned to this bus.',
                    409
                );
            }

            $driver = $bus->driver;
            $removedDriverId = $driver?->id;

            $bus->driver_id = null;
            $bus->save();

            if ($driver && strtolower($driver->availability_status) === 'assigned') {
                $driver->availability_status = 'Available';
                $driver->save();
            }

            return ApiResponse::success('Driver assignment removed successfully.', [
                'bus_id' => $bus->id,
                'driver_id' => null,
                'removed_driver_id' => $removedDriverId,
                'driver_status' => $driver ? strtolower($driver->availability_status) : null,
            ]);
        });
    }

    private function normalizeInput(Request $request): void
    {
        $input = $request->all();

        if (!array_key_exists('capacity', $input) && array_key_exists('seating_capacity', $input)) {
            $input['capacity'] = $input['seating_capacity'];
        }

        if (!array_key_exists('status', $input) && array_key_exists('bus_status', $input)) {
            $input['status'] = $input['bus_status'];
        }

        if (isset($input['status']) && is_string($input['status'])) {
            $input['status'] = strtolower(trim($input['status']));
        }

        $request->merge($input);
    }

    private function generateBusNumber(): string
    {
        do {
            $busNumber = 'BUS-' . strtoupper(Str::random(8));
        } while (Bus::where('bus_number', $busNumber)->exists());

        return $busNumber;
    }

    private function formatBus(Bus $bus): array
    {
        $driver = $bus->driver;

        return [
            'id' => $bus->id,
            'bus_number' => $bus->bus_number,
            'registration_number' => $bus->registration_number,
            'bus_model' => $bus->bus_model,
            'seating_capacity' => $bus->seating_capacity,
            'bus_status' => $bus->bus_status,
            'capacity' => $bus->seating_capacity,
            'status' => strtolower($bus->bus_status),
            'driver_id' => $driver?->id,
            'driver' => $driver ? [
                'id' => $driver->id,
                'driver_code' => $driver->driver_code,
                'name' => $driver->user?->name,
            ] : null,
        ];
    }
}
