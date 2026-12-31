<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DriverController extends Controller
{
    private const ALLOWED_STATUSES = ['available', 'assigned', 'inactive', 'unavailable'];

    private const PROHIBITED_UPDATE_FIELDS = [
        'password' => ['prohibited'],
        'role' => ['prohibited'],
        'roles' => ['prohibited'],
        'user_id' => ['prohibited'],
        'remember_token' => ['prohibited'],
    ];

    public function index(Request $request): JsonResponse
    {
        $query = Driver::query()
            ->with(['user', 'assignedBus'])
            ->orderBy('id');

        if ($request->filled('status')) {
            $status = strtolower(trim((string) $request->query('status')));

            if ($status === 'available') {
                $query->where('availability_status', 'Available')
                    ->whereDoesntHave('assignedBus');
            } elseif (in_array($status, self::ALLOWED_STATUSES, true)) {
                $query->where('availability_status', ucfirst($status));
            }
        }

        $drivers = $query->get()
            ->map(fn (Driver $driver) => $this->formatDriver($driver))
            ->values();

        return ApiResponse::success('Drivers retrieved successfully.', $drivers);
    }

    public function show(int $id): JsonResponse
    {
        $driver = Driver::query()
            ->with(['user', 'assignedBus'])
            ->find($id);

        if (!$driver) {
            return ApiResponse::error('Driver not found.', 404);
        }

        return ApiResponse::success('Driver details retrieved successfully.', $this->formatDriver($driver));
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['nullable', 'string', 'min:8', 'max:100'],
            'driver_code' => ['nullable', 'string', 'max:50', Rule::unique('drivers', 'driver_code')],
            'license_number' => ['required', 'string', 'max:100', Rule::unique('drivers', 'license_number')],
            'license_expiry' => ['required', 'date'],
            'experience_years' => ['nullable', 'integer', 'min:0', 'max:60'],
            'status' => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        $driver = DB::transaction(function () use ($validated) {
            $driverRole = Role::where('name', 'Driver')->firstOrFail();

            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password'] ?? Str::password(24)),
            ]);

            $user->roles()->attach($driverRole->id);

            return Driver::create([
                'user_id' => $user->id,
                'driver_code' => $validated['driver_code'] ?? $this->generateDriverCode(),
                'license_number' => $validated['license_number'],
                'license_expiry' => $validated['license_expiry'],
                'experience_years' => $validated['experience_years'] ?? 0,
                'availability_status' => ucfirst($validated['status']),
            ]);
        });

        $driver->load(['user', 'assignedBus']);

        return ApiResponse::success('Driver registered successfully.', $this->formatDriver($driver), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $driver = Driver::with('user')->find($id);

        if (!$driver || !$driver->user) {
            return ApiResponse::error('Driver not found.', 404);
        }

        $this->normalizeInput($request);

        $validator = Validator::make($request->all(), array_merge([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'required', 'string', 'max:20'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($driver->user_id),
            ],
            'license_number' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('drivers', 'license_number')->ignore($driver->id),
            ],
            'license_expiry' => ['sometimes', 'required', 'date'],
            'experience_years' => ['sometimes', 'required', 'integer', 'min:0', 'max:60'],
            'status' => ['sometimes', 'required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ], self::PROHIBITED_UPDATE_FIELDS));

        if ($validator->fails()) {
            return ApiResponse::error('Validation failed.', 422, $validator->errors());
        }

        $validated = $validator->validated();

        if ($validated === []) {
            return ApiResponse::error('Validation failed.', 422, [
                'fields' => ['At least one permitted driver field is required.'],
            ]);
        }

        DB::transaction(function () use ($driver, $validated) {
            $userUpdates = [];

            if (array_key_exists('name', $validated)) {
                $userUpdates['name'] = $validated['name'];
            }

            if (array_key_exists('phone', $validated)) {
                $userUpdates['phone'] = $validated['phone'];
            }

            if (array_key_exists('email', $validated)) {
                $userUpdates['email'] = strtolower(trim($validated['email']));
            }

            if ($userUpdates !== []) {
                $driver->user->fill($userUpdates)->save();
            }

            $driverUpdates = [];

            if (array_key_exists('license_number', $validated)) {
                $driverUpdates['license_number'] = $validated['license_number'];
            }

            if (array_key_exists('license_expiry', $validated)) {
                $driverUpdates['license_expiry'] = $validated['license_expiry'];
            }

            if (array_key_exists('experience_years', $validated)) {
                $driverUpdates['experience_years'] = $validated['experience_years'];
            }

            if (array_key_exists('status', $validated)) {
                $driverUpdates['availability_status'] = ucfirst($validated['status']);
            }

            if ($driverUpdates !== []) {
                $driver->fill($driverUpdates)->save();
            }
        });

        $driver->load(['user', 'assignedBus']);

        return ApiResponse::success('Driver updated successfully.', $this->formatDriver($driver));
    }

    public function destroy(int $id): JsonResponse
    {
        $driver = Driver::with('user')->find($id);

        if (!$driver) {
            return ApiResponse::error('Driver not found.', 404);
        }

        if ($driver->trips()->exists() || $driver->boardingRecords()->exists() || $driver->assignedBus()->exists()) {
            return ApiResponse::error(
                'Driver cannot be deleted because they have existing trip or boarding records or an active bus assignment. Update the driver status to Inactive instead.',
                409
            );
        }

        DB::transaction(function () use ($driver) {
            $user = $driver->user;

            $driver->delete();

            if ($user) {
                $user->delete();
            }
        });

        return ApiResponse::success('Driver deleted successfully.', null);
    }

    private function normalizeInput(Request $request): void
    {
        $input = $request->all();

        if (!array_key_exists('status', $input) && array_key_exists('availability_status', $input)) {
            $input['status'] = $input['availability_status'];
        }

        if (!array_key_exists('license_number', $input) && array_key_exists('licence_number', $input)) {
            $input['license_number'] = $input['licence_number'];
        }

        if (!array_key_exists('license_expiry', $input) && array_key_exists('licence_expiry', $input)) {
            $input['license_expiry'] = $input['licence_expiry'];
        }

        if (isset($input['status']) && is_string($input['status'])) {
            $input['status'] = strtolower(trim($input['status']));
        }

        if (isset($input['email']) && is_string($input['email'])) {
            $input['email'] = strtolower(trim($input['email']));
        }

        $request->merge($input);
    }

    private function generateDriverCode(): string
    {
        do {
            $driverCode = 'DRV-' . strtoupper(Str::random(8));
        } while (Driver::where('driver_code', $driverCode)->exists());

        return $driverCode;
    }

    private function formatDriver(Driver $driver): array
    {
        $user = $driver->user;
        $bus = $driver->assignedBus;

        return [
            'id' => $driver->id,
            'driver_code' => $driver->driver_code,
            'name' => $user?->name,
            'phone' => $user?->phone,
            'email' => $user?->email,
            'license_number' => $driver->license_number,
            'license_expiry' => $driver->license_expiry?->format('Y-m-d'),
            'experience_years' => $driver->experience_years,
            'status' => strtolower($driver->availability_status),
            'availability_status' => $driver->availability_status,
            'assigned_bus' => $bus ? [
                'id' => $bus->id,
                'bus_number' => $bus->bus_number,
                'registration_number' => $bus->registration_number,
                'bus_model' => $bus->bus_model,
            ] : null,
        ];
    }
}
