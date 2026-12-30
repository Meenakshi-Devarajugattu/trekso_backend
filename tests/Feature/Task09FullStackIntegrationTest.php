<?php

namespace Tests\Feature;

use App\Models\Bus;
use App\Models\Driver;
use App\Models\Role;
use App\Models\Route as RouteModel;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 09 - backend integration scenarios for admin bus and driver management.
 */
class Task09FullStackIntegrationTest extends TestCase
{
    use RefreshDatabase;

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

    private function createAdmin(): User
    {
        return $this->createUserWithRole(
            'Transport Admin',
            'task09.admin@example.com',
            'Task 09 Admin'
        );
    }

    private function headers(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('task09-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createDriver(
        string $code = 'DRV-T09-01',
        string $status = 'Available',
        string $name = 'Task 09 Driver',
        string $email = 'task09.driver@example.com'
    ): Driver {
        $driverUser = $this->createUserWithRole('Driver', $email, $name);

        return Driver::create([
            'user_id' => $driverUser->id,
            'driver_code' => $code,
            'license_number' => 'LIC-' . $code,
            'license_expiry' => '2029-12-31',
            'experience_years' => 4,
            'availability_status' => $status,
        ]);
    }

    private function createBus(
        string $registration = 'AP16T09001',
        int $capacity = 40,
        string $status = 'Active'
    ): Bus {
        return Bus::create([
            'bus_number' => 'BUS-' . $registration,
            'registration_number' => $registration,
            'bus_model' => 'Task 09 Test Bus',
            'seating_capacity' => $capacity,
            'bus_status' => $status,
        ]);
    }

    public function test_01_register_a_new_bus_creates_bus(): void
    {
        $admin = $this->createAdmin();

        $response = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16T09NEW',
                'capacity' => 42,
                'status' => 'active',
            ]);

        $response->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Bus registered successfully.',
                'data' => [
                    'registration_number' => 'AP16T09NEW',
                    'capacity' => 42,
                    'status' => 'active',
                ],
            ]);

        $this->assertDatabaseHas('buses', [
            'id' => $response->json('data.id'),
            'registration_number' => 'AP16T09NEW',
            'seating_capacity' => 42,
            'bus_status' => 'Active',
        ]);
    }

    public function test_02_retrieve_all_buses_returns_bus_list(): void
    {
        $admin = $this->createAdmin();
        $bus = $this->createBus('AP16T09LIST', 48, 'Active');

        $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Buses retrieved successfully.',
            ])
            ->assertJsonPath('data.0.id', $bus->id)
            ->assertJsonPath('data.0.registration_number', 'AP16T09LIST')
            ->assertJsonPath('data.0.capacity', 48)
            ->assertJsonPath('data.0.status', 'active');
    }

    public function test_03_update_bus_capacity_updates_capacity(): void
    {
        $admin = $this->createAdmin();
        $bus = $this->createBus('AP16T09UPD', 40, 'Active');

        $this->withHeaders($this->headers($admin))
            ->putJson('/api/v1/admin/buses/' . $bus->id, [
                'capacity' => 55,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Bus updated successfully.',
                'data' => [
                    'id' => $bus->id,
                    'registration_number' => 'AP16T09UPD',
                    'capacity' => 55,
                ],
            ]);

        $this->assertDatabaseHas('buses', [
            'id' => $bus->id,
            'seating_capacity' => 55,
        ]);
    }

    public function test_04_register_a_new_driver_creates_driver(): void
    {
        $admin = $this->createAdmin();

        $response = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/drivers', [
                'name' => 'Ramesh Task09',
                'phone' => '9876543210',
                'email' => 'ramesh.task09@example.com',
                'license_number' => 'LIC-T09-NEW',
                'license_expiry' => '2030-12-31',
                'experience_years' => 6,
                'status' => 'available',
            ]);

        $response->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Driver registered successfully.',
                'data' => [
                    'name' => 'Ramesh Task09',
                    'phone' => '9876543210',
                    'email' => 'ramesh.task09@example.com',
                    'license_number' => 'LIC-T09-NEW',
                    'status' => 'available',
                    'availability_status' => 'Available',
                ],
            ]);

        $this->assertDatabaseHas('drivers', [
            'id' => $response->json('data.id'),
            'license_number' => 'LIC-T09-NEW',
            'availability_status' => 'Available',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'ramesh.task09@example.com',
            'phone' => '9876543210',
        ]);
    }

    public function test_05_retrieve_all_drivers_returns_driver_list(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-T09-LIST', 'Available', 'Listed Driver', 'listed.task09@example.com');

        $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/drivers')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Drivers retrieved successfully.',
            ])
            ->assertJsonPath('data.0.id', $driver->id)
            ->assertJsonPath('data.0.name', 'Listed Driver')
            ->assertJsonPath('data.0.email', 'listed.task09@example.com')
            ->assertJsonPath('data.0.status', 'available');
    }

    public function test_06_update_driver_details_updates_driver(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-T09-UPD', 'Available', 'Old Driver Name', 'old.task09@example.com');

        $this->withHeaders($this->headers($admin))
            ->putJson('/api/v1/admin/drivers/' . $driver->id, [
                'name' => 'Updated Driver Name',
                'phone' => '9123456789',
                'email' => 'updated.task09@example.com',
                'experience_years' => 7,
                'status' => 'inactive',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Driver updated successfully.',
                'data' => [
                    'id' => $driver->id,
                    'name' => 'Updated Driver Name',
                    'phone' => '9123456789',
                    'email' => 'updated.task09@example.com',
                    'experience_years' => 7,
                    'status' => 'inactive',
                    'availability_status' => 'Inactive',
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $driver->user_id,
            'name' => 'Updated Driver Name',
            'phone' => '9123456789',
            'email' => 'updated.task09@example.com',
        ]);
        $this->assertDatabaseHas('drivers', [
            'id' => $driver->id,
            'experience_years' => 7,
            'availability_status' => 'Inactive',
        ]);
    }

    public function test_07_assign_available_driver_succeeds(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-T09-ASN', 'Available', 'Assignable Driver');
        $bus = $this->createBus('AP16T09ASN', 40, 'Active');

        $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Driver assigned successfully.',
                'data' => [
                    'bus_id' => $bus->id,
                    'registration_number' => 'AP16T09ASN',
                    'bus_status' => 'active',
                    'driver_id' => $driver->id,
                    'driver_name' => 'Assignable Driver',
                    'driver_status' => 'assigned',
                ],
            ]);

        $this->assertDatabaseHas('buses', [
            'id' => $bus->id,
            'driver_id' => $driver->id,
        ]);
        $this->assertDatabaseHas('drivers', [
            'id' => $driver->id,
            'availability_status' => 'Assigned',
        ]);
    }

    public function test_08_assign_already_assigned_driver_is_rejected(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-T09-CONFLICT', 'Available', 'Conflict Driver');
        $firstBus = $this->createBus('AP16T09BS1', 40, 'Active');
        $secondBus = $this->createBus('AP16T09BS2', 40, 'Active');
        $headers = $this->headers($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $firstBus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertOk();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $secondBus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Selected driver is already assigned to another bus.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $firstBus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Selected driver is already assigned to this bus.');

        $this->assertDatabaseHas('buses', ['id' => $firstBus->id, 'driver_id' => $driver->id]);
        $this->assertDatabaseHas('buses', ['id' => $secondBus->id, 'driver_id' => null]);
    }

    public function test_09_access_admin_api_as_employee_returns_403_forbidden(): void
    {
        $employee = $this->createUserWithRole('Employee', 'employee.task09@example.com', 'Task 09 Employee');
        $headers = $this->headers($employee);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/buses')
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/drivers')
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16EMPLOYEE',
                'capacity' => 40,
                'status' => 'active',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('buses', ['registration_number' => 'AP16EMPLOYEE']);
    }

    public function test_10_submit_invalid_bus_capacity_returns_422_validation_error(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16T09BAD1',
                'capacity' => 0,
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
            ])
            ->assertJsonValidationErrors(['capacity']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16T09BAD2',
                'capacity' => 101,
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);

        $this->assertDatabaseMissing('buses', ['registration_number' => 'AP16T09BAD1']);
        $this->assertDatabaseMissing('buses', ['registration_number' => 'AP16T09BAD2']);
    }

    public function test_11_register_duplicate_bus_number_returns_validation_error(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16T09DUP',
                'capacity' => 40,
                'status' => 'active',
            ])
            ->assertCreated();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16T09DUP',
                'capacity' => 44,
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
            ])
            ->assertJsonValidationErrors(['registration_number']);

        $this->assertSame(1, Bus::where('registration_number', 'AP16T09DUP')->count());
    }

    public function test_12_delete_bus_with_active_dependencies_is_prevented(): void
    {
        $admin = $this->createAdmin();
        $bus = $this->createBus('AP16T09TRIP', 40, 'Active');
        $driver = $this->createDriver('DRV-T09-TRIP', 'Assigned', 'Trip Driver', 'trip.task09@example.com');
        $bus->update(['driver_id' => $driver->id]);

        $route = RouteModel::create([
            'route_name' => 'Task 09 Test Route',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'route_status' => 'Active',
        ]);

        Trip::create([
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'route_id' => $route->id,
            'trip_date' => '2027-04-10',
            'departure_time' => '08:00:00',
            'arrival_time' => '09:00:00',
            'available_seats' => 40,
            'trip_status' => 'Scheduled',
        ]);

        $this->withHeaders($this->headers($admin))
            ->deleteJson('/api/v1/admin/buses/' . $bus->id)
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Bus cannot be deleted because it is associated with existing trips. Update its status to Inactive instead.',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertDatabaseHas('buses', ['id' => $bus->id]);
    }
}
