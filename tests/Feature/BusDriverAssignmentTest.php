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

class BusDriverAssignmentTest extends TestCase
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

    private function bearerHeaders(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('bus-driver-assignment-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createAdmin(): User
    {
        return $this->createUserWithRole('Transport Admin', 'admin.assignment@example.com', 'Admin User');
    }

    private function createDriver(
        string $code,
        string $status = 'Available',
        string $name = 'Test Driver',
        ?string $email = null,
        ?string $license = null
    ): Driver {
        $driverUser = $this->createUserWithRole(
            'Driver',
            $email ?? strtolower($code) . '@example.com',
            $name
        );

        return Driver::create([
            'user_id' => $driverUser->id,
            'driver_code' => $code,
            'license_number' => $license ?? 'DL-' . $code,
            'license_expiry' => '2029-12-31',
            'experience_years' => 3,
            'availability_status' => $status,
        ]);
    }

    private function createBus(
        string $number,
        string $status = 'Active',
        ?int $driverId = null
    ): Bus {
        return Bus::create([
            'bus_number' => $number,
            'registration_number' => 'REG-' . $number,
            'bus_model' => 'Test Bus Model',
            'seating_capacity' => 40,
            'bus_status' => $status,
            'driver_id' => $driverId,
        ]);
    }

    private function createTrip(Bus $bus, Driver $driver): Trip
    {
        $route = RouteModel::create([
            'route_name' => 'Assignment Test Route',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'route_status' => 'Active',
        ]);

        return Trip::create([
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'route_id' => $route->id,
            'trip_date' => '2027-03-10',
            'departure_time' => '08:00:00',
            'arrival_time' => '09:00:00',
            'available_seats' => 40,
            'trip_status' => 'Scheduled',
        ]);
    }

    public function test_admin_can_retrieve_available_drivers_and_active_buses(): void
    {
        $admin = $this->createAdmin();

        $availableDriver = $this->createDriver('DRV-AVAIL', 'Available', 'Available Driver');
        $unavailableDriver = $this->createDriver('DRV-UNAVAIL', 'Unavailable', 'Unavailable Driver');
        $this->createDriver('DRV-ASSIGNED', 'Assigned', 'Assigned Driver');

        $activeBus = $this->createBus('BUS-ACTIVE', 'Active');
        $inactiveBus = $this->createBus('BUS-INACTIVE', 'Inactive');
        $this->createBus('BUS-MAINT', 'Maintenance');

        $driversResponse = $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/drivers?status=available')
            ->assertOk()
            ->assertJsonPath('message', 'Drivers retrieved successfully.');

        $driverIds = collect($driversResponse->json('data'))->pluck('id')->all();
        $this->assertSame([$availableDriver->id], $driverIds);
        $this->assertNotContains($unavailableDriver->id, $driverIds);

        $busesResponse = $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/buses?status=active')
            ->assertOk()
            ->assertJsonPath('message', 'Buses retrieved successfully.');

        $busIds = collect($busesResponse->json('data'))->pluck('id')->all();
        $this->assertSame([$activeBus->id], $busIds);
        $this->assertNotContains($inactiveBus->id, $busIds);
    }

    public function test_admin_can_assign_an_available_driver_to_an_active_bus_and_retrieve_assignment(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-ASSIGN', 'Available', 'Ramesh Kumar');
        $bus = $this->createBus('BUS-ASSIGN', 'Active');

        $this->withHeaders($this->bearerHeaders($admin))
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Driver assigned successfully.',
                'errors' => null,
                'data' => [
                    'bus_id' => $bus->id,
                    'registration_number' => 'REG-BUS-ASSIGN',
                    'bus_status' => 'active',
                    'driver_id' => $driver->id,
                    'driver_name' => 'Ramesh Kumar',
                    'driver_status' => 'assigned',
                ],
            ]);

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'driver_id' => $driver->id]);
        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'availability_status' => 'Assigned']);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertJsonPath('data.driver_id', $driver->id)
            ->assertJsonPath('data.driver.id', $driver->id)
            ->assertJsonPath('data.driver.name', 'Ramesh Kumar');

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assigned_bus.id', $bus->id)
            ->assertJsonPath('data.assigned_bus.bus_number', 'BUS-ASSIGN');
    }

    public function test_assignment_rules_are_enforced(): void
    {
        $admin = $this->createAdmin();
        $availableDriver = $this->createDriver('DRV-ONE', 'Available', 'Driver One');
        $unavailableDriver = $this->createDriver('DRV-TWO', 'Unavailable', 'Driver Two');
        $activeBus = $this->createBus('BUS-ONE', 'Active');
        $otherActiveBus = $this->createBus('BUS-TWO', 'Active');
        $inactiveBus = $this->createBus('BUS-OFF', 'Inactive');
        $maintenanceBus = $this->createBus('BUS-MAINT', 'Maintenance');
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $activeBus->id . '/assign-driver', [
                'driver_id' => $unavailableDriver->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Selected driver is not available for assignment.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $inactiveBus->id . '/assign-driver', [
                'driver_id' => $availableDriver->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Only active buses can receive a driver assignment.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $maintenanceBus->id . '/assign-driver', [
                'driver_id' => $availableDriver->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Only active buses can receive a driver assignment.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $activeBus->id . '/assign-driver', [
                'driver_id' => $availableDriver->id,
            ])
            ->assertOk();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $activeBus->id . '/assign-driver', [
                'driver_id' => $availableDriver->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Selected driver is already assigned to this bus.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $otherActiveBus->id . '/assign-driver', [
                'driver_id' => $availableDriver->id,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Selected driver is already assigned to another bus.');

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $activeBus->id . '/assign-driver', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['driver_id']);
    }

    public function test_changing_assigned_driver_releases_previous_driver_and_preserves_trip_records(): void
    {
        $admin = $this->createAdmin();
        $oldDriver = $this->createDriver('DRV-OLD', 'Assigned', 'Old Driver');
        $newDriver = $this->createDriver('DRV-NEW', 'Available', 'New Driver');
        $bus = $this->createBus('BUS-CHANGE', 'Active', $oldDriver->id);
        $trip = $this->createTrip($bus, $oldDriver);
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
                'driver_id' => $newDriver->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.bus_id', $bus->id)
            ->assertJsonPath('data.driver_id', $newDriver->id)
            ->assertJsonPath('data.driver_status', 'assigned');

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'driver_id' => $newDriver->id]);
        $this->assertDatabaseHas('drivers', ['id' => $newDriver->id, 'availability_status' => 'Assigned']);
        $this->assertDatabaseHas('drivers', ['id' => $oldDriver->id, 'availability_status' => 'Available']);
        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'bus_id' => $bus->id,
            'driver_id' => $oldDriver->id,
            'trip_status' => 'Scheduled',
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/drivers?status=available')
            ->assertOk()
            ->assertJsonFragment(['id' => $oldDriver->id])
            ->assertJsonMissing(['id' => $newDriver->id]);
    }

    public function test_admin_can_remove_assignment_and_driver_becomes_available_again(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-REMOVE', 'Assigned', 'Removable Driver');
        $bus = $this->createBus('BUS-REMOVE', 'Active', $driver->id);
        $trip = $this->createTrip($bus, $driver);
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Driver assignment removed successfully.',
                'data' => [
                    'bus_id' => $bus->id,
                    'driver_id' => null,
                    'removed_driver_id' => $driver->id,
                    'driver_status' => 'available',
                ],
            ]);

        $this->assertDatabaseHas('buses', ['id' => $bus->id, 'driver_id' => null]);
        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'availability_status' => 'Available']);
        $this->assertDatabaseHas('trips', [
            'id' => $trip->id,
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertJsonPath('data.driver_id', null)
            ->assertJsonPath('data.driver', null);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
            ->assertStatus(409)
            ->assertJsonPath('message', 'No driver is currently assigned to this bus.');
    }

    public function test_assignment_endpoints_require_an_authenticated_admin(): void
    {
        $driver = $this->createDriver('DRV-AUTH', 'Available', 'Auth Driver');
        $bus = $this->createBus('BUS-AUTH', 'Active');

        $this->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
            'driver_id' => $driver->id,
        ])->assertUnauthorized();

        $employee = $this->createUserWithRole('Employee', 'employee.assignment@example.com', 'Employee User');

        $this->withHeaders($this->bearerHeaders($employee))
            ->postJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver', [
                'driver_id' => $driver->id,
            ])
            ->assertForbidden();
    }

    public function test_assigned_driver_cannot_be_deleted_until_assignment_is_removed(): void
    {
        $admin = $this->createAdmin();
        $driver = $this->createDriver('DRV-DELETE', 'Assigned', 'Assigned Driver');
        $bus = $this->createBus('BUS-DELETE', 'Active', $driver->id);
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Driver cannot be deleted because they have existing trip or boarding records or an active bus assignment. Update the driver status to Inactive instead.'
            );

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/admin/buses/' . $bus->id . '/assign-driver')
            ->assertOk();

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/admin/drivers/' . $driver->id)
            ->assertOk()
            ->assertJsonPath('message', 'Driver deleted successfully.');
    }
}
