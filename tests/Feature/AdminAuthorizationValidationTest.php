<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminAuthorizationValidationTest extends TestCase
{
    use RefreshDatabase;

    private const MANAGEMENT_ENDPOINTS = [
        ['GET', '/api/v1/admin/buses'],
        ['POST', '/api/v1/admin/buses'],
        ['GET', '/api/v1/admin/buses/1'],
        ['PUT', '/api/v1/admin/buses/1'],
        ['DELETE', '/api/v1/admin/buses/1'],
        ['POST', '/api/v1/admin/buses/1/assign-driver'],
        ['DELETE', '/api/v1/admin/buses/1/assign-driver'],
        ['GET', '/api/v1/admin/drivers'],
        ['POST', '/api/v1/admin/drivers'],
        ['GET', '/api/v1/admin/drivers/1'],
        ['PUT', '/api/v1/admin/drivers/1'],
        ['DELETE', '/api/v1/admin/drivers/1'],
        ['GET', '/api/v1/admin/routes'],
        ['POST', '/api/v1/admin/routes'],
        ['GET', '/api/v1/admin/routes/1'],
        ['PUT', '/api/v1/admin/routes/1'],
        ['PATCH', '/api/v1/admin/routes/1/status'],
        ['GET', '/api/v1/admin/routes/1/stops'],
        ['POST', '/api/v1/admin/routes/1/stops'],
        ['PUT', '/api/v1/admin/routes/1/stops/1'],
        ['DELETE', '/api/v1/admin/routes/1/stops/1'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'Driver']);
    }

    private function createUserWithRole(string $roleName, string $email, string $name): User
    {
        $role = Role::firstOrCreate(['name' => $roleName]);

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'Password@123',
        ]);

        $user->roles()->attach($role->id);

        return $user;
    }

    private function bearerHeaders(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('admin-security-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createAdmin(): User
    {
        return $this->createUserWithRole('Transport Admin', 'admin.security@example.com', 'Admin User');
    }

    private function createAvailableDriver(string $code = 'DRV-SEC-01'): Driver
    {
        $driverUser = $this->createUserWithRole('Driver', strtolower($code) . '@example.com', 'Security Driver');

        return Driver::create([
            'user_id' => $driverUser->id,
            'driver_code' => $code,
            'license_number' => 'DL-' . $code,
            'license_expiry' => '2029-12-31',
            'experience_years' => 3,
            'availability_status' => 'Available',
        ]);
    }

    private function createActiveBus(string $number = 'BUS-SEC-01'): Bus
    {
        return Bus::create([
            'bus_number' => $number,
            'registration_number' => 'REG-' . $number,
            'bus_model' => 'Security Test Bus',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
        ]);
    }

    public function test_every_management_endpoint_requires_authentication(): void
    {
        foreach (self::MANAGEMENT_ENDPOINTS as [$method, $uri]) {
            $this->json($method, $uri, ['driver_id' => 1])
                ->assertUnauthorized()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                    'errors' => null,
                    'data' => null,
                ]);
        }
    }

    public function test_employee_and_driver_cannot_access_any_admin_management_endpoint(): void
    {
        $employee = $this->createUserWithRole('Employee', 'employee.security@example.com', 'Employee User');
        $driverUser = $this->createUserWithRole('Driver', 'driver.security@example.com', 'Driver User');

        foreach ([$employee, $driverUser] as $user) {
            $headers = $this->bearerHeaders($user);

            foreach (self::MANAGEMENT_ENDPOINTS as [$method, $uri]) {
                $this->json($method, $uri, ['driver_id' => 1], $headers)
                    ->assertForbidden()
                    ->assertExactJson([
                        'success' => false,
                        'message' => 'You do not have permission to access this resource.',
                        'errors' => null,
                        'data' => null,
                    ]);
            }
        }
    }

    public function test_admin_can_access_management_endpoints(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/routes')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_duplicate_bus_and_driver_data_return_422_validation_errors(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16SEC001',
                'capacity' => 40,
                'status' => 'active',
            ])
            ->assertCreated();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16SEC001',
                'capacity' => 40,
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJsonStructure(['success', 'message', 'errors', 'data'])
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonValidationErrors(['registration_number']);

        $driverPayload = [
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'ramesh.security@example.com',
            'driver_code' => 'DRV-SEC-100',
            'license_number' => 'DL-SEC-100',
            'license_expiry' => '2029-12-31',
            'status' => 'available',
        ];

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/drivers', $driverPayload)
            ->assertCreated();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/drivers', $driverPayload)
            ->assertUnprocessable()
            ->assertJsonStructure(['success', 'message', 'errors', 'data'])
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['email', 'driver_code', 'license_number']);
    }

    public function test_missing_bus_or_driver_returns_404_with_consistent_response(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->bearerHeaders($admin);

        foreach (['getJson', 'putJson', 'deleteJson'] as $method) {
            $payload = $method === 'putJson' ? ['status' => 'inactive'] : [];

            $this->withHeaders($headers)
                ->{$method}('/api/v1/admin/buses/999999', $payload)
                ->assertNotFound()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Bus not found.',
                    'errors' => null,
                    'data' => null,
                ]);

            $this->withHeaders($headers)
                ->{$method}('/api/v1/admin/drivers/999999', $payload)
                ->assertNotFound()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Driver not found.',
                    'errors' => null,
                    'data' => null,
                ]);
        }
    }

    public function test_assignment_validates_bus_and_driver_ids_before_assigning(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->bearerHeaders($admin);
        $bus = $this->createActiveBus();
        $driver = $this->createAvailableDriver();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['driver_id']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', ['driver_id' => 'abc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['driver_id']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/999999/assign-driver', ['driver_id' => $driver->id])
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Bus not found.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', ['driver_id' => 999999])
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Driver not found.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_invalid_assignment_rules_return_409_conflict(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->bearerHeaders($admin);
        $availableDriver = $this->createAvailableDriver('DRV-SEC-409');
        $unavailableDriver = $this->createAvailableDriver('DRV-SEC-OFF');
        $unavailableDriver->update(['availability_status' => 'Unavailable']);
        $activeBus = $this->createActiveBus('BUS-SEC-409');
        $otherActiveBus = $this->createActiveBus('BUS-SEC-410');
        $maintenanceBus = $this->createActiveBus('BUS-SEC-MAINT');
        $maintenanceBus->update(['bus_status' => 'Maintenance']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $activeBus->id . '/assign-driver', ['driver_id' => $unavailableDriver->id])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Selected driver is not available for assignment.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $maintenanceBus->id . '/assign-driver', ['driver_id' => $availableDriver->id])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Only active buses can receive a driver assignment.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $activeBus->id . '/assign-driver', ['driver_id' => $availableDriver->id])
            ->assertOk();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $otherActiveBus->id . '/assign-driver', ['driver_id' => $availableDriver->id])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Selected driver is already assigned to another bus.');
    }

    public function test_unexpected_server_errors_are_generic_and_do_not_expose_database_details(): void
    {
        Route::middleware('api')->get('/api/v1/_test-server-error', function () {
            throw new \RuntimeException('SQLSTATE[HY000] [1045] Access denied for secret_database_user');
        });

        $this->getJson('/api/v1/_test-server-error')
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => 'An unexpected server error occurred.',
                'errors' => null,
                'data' => null,
            ]);
    }
}
