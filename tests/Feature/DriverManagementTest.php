<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\Role;
use App\Models\Route as RouteModel;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DriverManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(
            ['name' => 'Driver'],
            ['description' => 'Driver who manages assigned bus trips and boarding']
        );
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
            'Authorization' => 'Bearer ' . $user->createToken('driver-management-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function registerDriver(User $admin, array $overrides = []): array
    {
        $payload = array_merge([
            'name' => 'Ramesh Kumar',
            'phone' => '9876543210',
            'email' => 'ramesh.driver@example.com',
            'driver_code' => 'DRV-TEST-01',
            'license_number' => 'DL-TEST-0001',
            'license_expiry' => '2029-12-31',
            'experience_years' => 4,
            'status' => 'available',
        ], $overrides);

        $response = $this->withHeaders($this->bearerHeaders($admin))
            ->postJson('/api/v1/admin/drivers', $payload);

        return [$response, $payload];
    }

    private function createTripForDriver(Driver $driver, User $admin): Trip
    {
        $bus = Bus::create([
            'bus_number' => 'BUS-DRV-TEST',
            'registration_number' => 'AP16DRVTST',
            'bus_model' => 'Ashok Leyland',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
            'driver_id' => $driver->id,
        ]);

        $route = RouteModel::create([
            'route_name' => 'Vijayawada to Guntur Express',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'route_status' => 'Active',
        ]);

        return Trip::create([
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'route_id' => $route->id,
            'trip_date' => '2027-02-10',
            'departure_time' => '08:00:00',
            'arrival_time' => '09:00:00',
            'available_seats' => 40,
            'trip_status' => 'Scheduled',
        ]);
    }

    public function test_admin_can_register_list_and_view_a_driver(): void
    {
        $admin = $this->createUserWithRole('Transport Admin', 'admin.driver@example.com', 'Admin User');

        [$response] = $this->registerDriver($admin);

        $response->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Driver registered successfully.',
                'errors' => null,
                'data' => [
                    'driver_code' => 'DRV-TEST-01',
                    'name' => 'Ramesh Kumar',
                    'phone' => '9876543210',
                    'email' => 'ramesh.driver@example.com',
                    'license_number' => 'DL-TEST-0001',
                    'license_expiry' => '2029-12-31',
                    'experience_years' => 4,
                    'status' => 'available',
                    'availability_status' => 'Available',
                    'assigned_bus' => null,
                ],
            ])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.user_id');

        $driverId = $response->json('data.id');

        $this->assertDatabaseHas('drivers', [
            'id' => $driverId,
            'driver_code' => 'DRV-TEST-01',
            'license_number' => 'DL-TEST-0001',
            'availability_status' => 'Available',
        ]);

        $driverUser = User::where('email', 'ramesh.driver@example.com')->firstOrFail();
        $this->assertTrue($driverUser->roles()->where('name', 'Driver')->exists());

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('message', 'Drivers retrieved successfully.')
            ->assertJsonPath('data.0.id', $driverId)
            ->assertJsonPath('data.0.name', 'Ramesh Kumar')
            ->assertJsonPath('data.0.phone', '9876543210')
            ->assertJsonPath('data.0.email', 'ramesh.driver@example.com')
            ->assertJsonPath('data.0.status', 'available')
            ->assertJsonPath('data.0.assigned_bus', null);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/drivers/' . $driverId)
            ->assertOk()
            ->assertJsonPath('message', 'Driver details retrieved successfully.')
            ->assertJsonPath('data.id', $driverId)
            ->assertJsonPath('data.assigned_bus', null);
    }

    public function test_driver_list_includes_assigned_bus_when_a_trip_exists(): void
    {
        $admin = $this->createUserWithRole('Transport Admin', 'admin.driver@example.com', 'Admin User');

        [$response] = $this->registerDriver($admin);
        $driver = Driver::findOrFail($response->json('data.id'));
        $trip = $this->createTripForDriver($driver, $admin);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJsonPath('data.0.id', $driver->id)
            ->assertJsonPath('data.0.assigned_bus.id', $trip->bus_id)
            ->assertJsonPath('data.0.assigned_bus.bus_number', 'BUS-DRV-TEST')
            ->assertJsonPath('data.0.assigned_bus.registration_number', 'AP16DRVTST');

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertOk()
            ->assertJsonPath('data.assigned_bus.id', $trip->bus_id);
    }

    public function test_admin_can_update_permitted_driver_and_user_fields_without_touching_credentials_or_roles(): void
    {
        $admin = $this->createUserWithRole('Transport Admin', 'admin.driver@example.com', 'Admin User');

        [$response] = $this->registerDriver($admin);
        $driver = Driver::findOrFail($response->json('data.id'));
        $driverUser = $driver->user;
        $originalPassword = $driverUser->password;
        $originalRoles = $driverUser->roles()->pluck('roles.id')->all();

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/drivers/' . $driver->id, [
                'name' => 'Ramesh Kumar Updated',
                'phone' => '9123456789',
                'email' => 'ramesh.updated@example.com',
                'status' => 'assigned',
                'experience_years' => 6,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Driver updated successfully.',
                'data' => [
                    'id' => $driver->id,
                    'name' => 'Ramesh Kumar Updated',
                    'phone' => '9123456789',
                    'email' => 'ramesh.updated@example.com',
                    'experience_years' => 6,
                    'status' => 'assigned',
                    'availability_status' => 'Assigned',
                ],
            ]);

        $driverUser->refresh();
        $this->assertSame($originalPassword, $driverUser->password);
        $this->assertSame($originalRoles, $driverUser->roles()->pluck('roles.id')->all());
        $this->assertTrue(Hash::check('Password@123', $driverUser->password) === false);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/drivers/' . $driver->id, [
                'password' => 'Hacked@12345',
                'user_id' => 999,
                'role' => 'Transport Admin',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password', 'user_id', 'role']);

        $driverUser->refresh();
        $this->assertSame($originalPassword, $driverUser->password);
        $this->assertSame($originalRoles, $driverUser->roles()->pluck('roles.id')->all());
    }

    public function test_driver_registration_and_update_validation_rules_are_enforced(): void
    {
        $admin = $this->createUserWithRole('Transport Admin', 'admin.driver@example.com', 'Admin User');

        [$response] = $this->registerDriver($admin);
        $driver = Driver::findOrFail($response->json('data.id'));

        [$duplicateResponse] = $this->registerDriver($admin, [
            'email' => 'another.driver@example.com',
        ]);
        $duplicateResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['driver_code', 'license_number']);

        $this->withHeaders($this->bearerHeaders($admin))
            ->postJson('/api/v1/admin/drivers', [
                'name' => '',
                'phone' => '',
                'email' => 'not-an-email',
                'license_number' => '',
                'license_expiry' => 'not-a-date',
                'experience_years' => -1,
                'status' => 'sleeping',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'name',
                'phone',
                'email',
                'license_number',
                'license_expiry',
                'experience_years',
                'status',
            ]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/drivers/' . $driver->id, [
                'email' => 'admin.driver@example.com',
                'status' => 'unknown',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'status']);
    }

    public function test_driver_endpoints_require_an_authenticated_admin(): void
    {
        $this->getJson('/api/v1/admin/drivers')->assertUnauthorized();

        $employee = $this->createUserWithRole('Employee', 'employee.driver@example.com', 'Employee User');

        $this->withHeaders($this->bearerHeaders($employee))
            ->getJson('/api/v1/admin/drivers')
            ->assertForbidden();
    }

    public function test_admin_can_delete_a_driver_without_trip_or_boarding_records(): void
    {
        $admin = $this->createUserWithRole('Transport Admin', 'admin.driver@example.com', 'Admin User');

        [$response] = $this->registerDriver($admin);
        $driverId = $response->json('data.id');
        $driverUser = Driver::findOrFail($driverId)->user;

        $this->withHeaders($this->bearerHeaders($admin))
            ->deleteJson('/api/v1/admin/drivers/' . $driverId)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Driver deleted successfully.',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertDatabaseMissing('drivers', ['id' => $driverId]);
        $this->assertDatabaseMissing('users', ['id' => $driverUser->id]);
    }

    public function test_driver_with_existing_trip_cannot_be_deleted_and_can_be_deactivated(): void
    {
        $admin = $this->createUserWithRole('Transport Admin', 'admin.driver@example.com', 'Admin User');

        [$response] = $this->registerDriver($admin);
        $driver = Driver::findOrFail($response->json('data.id'));
        $this->createTripForDriver($driver, $admin);

        $this->withHeaders($this->bearerHeaders($admin))
            ->deleteJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Driver cannot be deleted because they have existing trip or boarding records or an active bus assignment. Update the driver status to Inactive instead.',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/drivers/' . $driver->id, ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonPath('data.availability_status', 'Inactive');
    }
}
