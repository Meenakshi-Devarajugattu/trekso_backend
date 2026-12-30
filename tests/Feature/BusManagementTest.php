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

class BusManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $roleName, string $email = 'admin.bus@example.com', string $name = 'Admin User'): User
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
            'Authorization' => 'Bearer ' . $user->createToken('bus-management-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createBusWithTrip(User $admin): array
    {
        $bus = Bus::create([
            'bus_number' => 'BUS-TRIP-01',
            'registration_number' => 'AP16TRIP01',
            'bus_model' => 'Volvo 9400',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
        ]);

        $driverUser = $this->createUser('Driver', 'driver.bus@example.com', 'Arjun Kumar');

        $driver = Driver::create([
            'user_id' => $driverUser->id,
            'driver_code' => 'DRV-BUS-01',
            'license_number' => 'LIC-BUS-01',
            'license_expiry' => '2028-12-31',
            'experience_years' => 5,
            'availability_status' => 'Assigned',
        ]);

        $bus->update(['driver_id' => $driver->id]);

        $route = RouteModel::create([
            'route_name' => 'Vijayawada to Guntur Express',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'route_status' => 'Active',
        ]);

        Trip::create([
            'bus_id' => $bus->id,
            'driver_id' => $driver->id,
            'route_id' => $route->id,
            'trip_date' => '2027-01-10',
            'departure_time' => '08:00:00',
            'arrival_time' => '09:00:00',
            'available_seats' => 40,
            'trip_status' => 'Scheduled',
        ]);

        return [$bus, $driver];
    }

    public function test_admin_can_register_list_and_view_a_bus(): void
    {
        $admin = $this->createUser('Transport Admin');

        $createResponse = $this->withHeaders($this->bearerHeaders($admin))
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16AB1234',
                'capacity' => 40,
                'status' => 'active',
            ]);

        $createResponse->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Bus registered successfully.',
                'errors' => null,
                'data' => [
                    'registration_number' => 'AP16AB1234',
                    'capacity' => 40,
                    'status' => 'active',
                    'seating_capacity' => 40,
                    'bus_status' => 'Active',
                    'driver' => null,
                ],
            ]);

        $busId = $createResponse->json('data.id');

        $this->assertDatabaseHas('buses', [
            'id' => $busId,
            'registration_number' => 'AP16AB1234',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
        ]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Buses retrieved successfully.',
                'errors' => null,
            ])
            ->assertJsonPath('data.0.id', $busId)
            ->assertJsonPath('data.0.registration_number', 'AP16AB1234')
            ->assertJsonPath('data.0.capacity', 40)
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.driver', null);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/buses/' . $busId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Bus details retrieved successfully.',
                'data' => [
                    'id' => $busId,
                    'registration_number' => 'AP16AB1234',
                    'capacity' => 40,
                    'status' => 'active',
                ],
            ]);
    }

    public function test_bus_list_includes_assigned_driver_when_a_trip_exists(): void
    {
        $admin = $this->createUser('Transport Admin');
        [$bus, $driver] = $this->createBusWithTrip($admin);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/buses')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bus->id)
            ->assertJsonPath('data.0.driver.id', $driver->id)
            ->assertJsonPath('data.0.driver.driver_code', 'DRV-BUS-01')
            ->assertJsonPath('data.0.driver.name', 'Arjun Kumar');

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertJsonPath('data.driver.id', $driver->id);
    }

    public function test_admin_can_update_a_bus_and_registration_number_remains_unique(): void
    {
        $admin = $this->createUser('Transport Admin');

        $bus = Bus::create([
            'bus_number' => 'BUS-EDIT-01',
            'registration_number' => 'AP16EDIT01',
            'bus_model' => 'Ashok Leyland',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
        ]);

        $otherBus = Bus::create([
            'bus_number' => 'BUS-EDIT-02',
            'registration_number' => 'AP16EDIT02',
            'bus_model' => 'Tata Starbus',
            'seating_capacity' => 50,
            'bus_status' => 'Active',
        ]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/buses/' . $bus->id, [
                'registration_number' => 'AP16EDIT01',
                'capacity' => 45,
                'status' => 'maintenance',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Bus updated successfully.',
                'data' => [
                    'id' => $bus->id,
                    'registration_number' => 'AP16EDIT01',
                    'capacity' => 45,
                    'status' => 'maintenance',
                    'bus_status' => 'Maintenance',
                ],
            ]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/buses/' . $bus->id, [
                'registration_number' => $otherBus->registration_number,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['registration_number']);
    }

    public function test_bus_registration_and_update_validation_rules_are_enforced(): void
    {
        $admin = $this->createUser('Transport Admin');

        $bus = Bus::create([
            'bus_number' => 'BUS-VALID-01',
            'registration_number' => 'AP16VALID1',
            'bus_model' => 'Ashok Leyland',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
        ]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->postJson('/api/v1/admin/buses', [
                'registration_number' => 'AP16VALID1',
                'capacity' => 0,
                'status' => 'broken',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['registration_number', 'capacity', 'status']);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/buses/' . $bus->id, ['capacity' => 101])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);
    }

    public function test_bus_endpoints_require_an_authenticated_admin(): void
    {
        $this->postJson('/api/v1/admin/buses', [
            'registration_number' => 'AP16AUTH01',
            'capacity' => 40,
            'status' => 'active',
        ])->assertUnauthorized();

        $employee = $this->createUser('Employee', 'employee.bus@example.com', 'Employee User');

        $this->withHeaders($this->bearerHeaders($employee))
            ->getJson('/api/v1/admin/buses')
            ->assertForbidden();
    }

    public function test_admin_can_delete_a_bus_without_trips(): void
    {
        $admin = $this->createUser('Transport Admin');

        $bus = Bus::create([
            'bus_number' => 'BUS-DEL-01',
            'registration_number' => 'AP16DEL001',
            'bus_model' => 'Ashok Leyland',
            'seating_capacity' => 40,
            'bus_status' => 'Active',
        ]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->deleteJson('/api/v1/admin/buses/' . $bus->id)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Bus deleted successfully.',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertDatabaseMissing('buses', ['id' => $bus->id]);
    }

    public function test_bus_with_existing_trip_cannot_be_deleted_and_can_be_deactivated(): void
    {
        $admin = $this->createUser('Transport Admin');
        [$bus] = $this->createBusWithTrip($admin);

        $this->withHeaders($this->bearerHeaders($admin))
            ->deleteJson('/api/v1/admin/buses/' . $bus->id)
            ->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Bus cannot be deleted because it is associated with existing trips. Update its status to Inactive instead.',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertDatabaseHas('buses', ['id' => $bus->id]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->putJson('/api/v1/admin/buses/' . $bus->id, ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive')
            ->assertJsonPath('data.bus_status', 'Inactive');
    }
}
