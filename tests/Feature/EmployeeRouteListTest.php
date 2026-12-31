<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as RouteModel;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeRouteListTest extends TestCase
{
    use RefreshDatabase;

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

    private function headers(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('employee-routes-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createRoute(
        string $code,
        string $name,
        string $start,
        string $end,
        string $status
    ): RouteModel {
        return RouteModel::create([
            'route_name' => $name,
            'route_code' => $code,
            'description' => 'Employee route list test route',
            'start_location' => $start,
            'end_location' => $end,
            'route_status' => $status,
        ]);
    }

    private function attachStop(
        RouteModel $route,
        string $name,
        string $location,
        int $order,
        bool $pickupAvailable,
        bool $dropAvailable
    ): void {
        $stop = Stop::create([
            'stop_name' => $name,
            'location' => $location,
        ]);

        RouteStop::create([
            'route_id' => $route->id,
            'stop_id' => $stop->id,
            'stop_order' => $order,
            'pickup_available' => $pickupAvailable,
            'drop_available' => $dropAvailable,
        ]);
    }

    public function test_authenticated_employee_gets_only_active_routes_with_ordered_stops_and_pickup_drop_info(): void
    {
        $employee = $this->createUserWithRole(
            'Employee',
            'employee.routes@example.com',
            'Route Employee'
        );

        $activeRoute = $this->createRoute(
            'VJA001',
            'Vijayawada to College',
            'Vijayawada',
            'Guntur',
            'Active'
        );

        // Insert out of sequence to verify the API always returns stop_order ascending.
        $this->attachStop($activeRoute, 'Benz Circle', 'Vijayawada', 2, true, true);
        $this->attachStop($activeRoute, 'College', 'Guntur', 4, false, true);
        $this->attachStop($activeRoute, 'Vijayawada Bus Stand', 'Vijayawada', 1, true, true);
        $this->attachStop($activeRoute, 'Ramavarappadu', 'Vijayawada', 3, true, false);

        $inactiveRoute = $this->createRoute(
            'VJA002',
            'Inactive College Route',
            'Vijayawada',
            'Tenali',
            'Inactive'
        );
        $this->attachStop($inactiveRoute, 'Tenali Bus Stand', 'Tenali', 1, true, true);

        $response = $this->withHeaders($this->headers($employee))
            ->getJson('/api/v1/employee/routes');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Available routes fetched successfully',
                'errors' => null,
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeRoute->id)
            ->assertJsonPath('data.0.route_name', 'Vijayawada to College')
            ->assertJsonPath('data.0.route_code', 'VJA001')
            ->assertJsonPath('data.0.start_location', 'Vijayawada')
            ->assertJsonPath('data.0.end_location', 'Guntur')
            ->assertJsonPath('data.0.starting_point', 'Vijayawada')
            ->assertJsonPath('data.0.destination', 'Guntur')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonCount(4, 'data.0.stops')
            ->assertJsonPath('data.0.stops.0.stop_name', 'Vijayawada Bus Stand')
            ->assertJsonPath('data.0.stops.0.stop_order', 1)
            ->assertJsonPath('data.0.stops.0.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.0.is_drop_point', true)
            ->assertJsonPath('data.0.stops.1.stop_name', 'Benz Circle')
            ->assertJsonPath('data.0.stops.1.stop_order', 2)
            ->assertJsonPath('data.0.stops.1.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.1.is_drop_point', true)
            ->assertJsonPath('data.0.stops.2.stop_name', 'Ramavarappadu')
            ->assertJsonPath('data.0.stops.2.stop_order', 3)
            ->assertJsonPath('data.0.stops.2.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.2.is_drop_point', false)
            ->assertJsonPath('data.0.stops.3.stop_name', 'College')
            ->assertJsonPath('data.0.stops.3.stop_order', 4)
            ->assertJsonPath('data.0.stops.3.is_pickup_point', false)
            ->assertJsonPath('data.0.stops.3.is_drop_point', true)
            ->assertJsonMissing(['route_name' => 'Inactive College Route'])
            ->assertJsonMissing(['id' => $inactiveRoute->id]);
    }

    public function test_employee_routes_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/v1/employee/routes')
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_admin_and_driver_cannot_access_employee_routes(): void
    {
        $admin = $this->createUserWithRole(
            'Transport Admin',
            'admin.employee.routes@example.com',
            'Route Test Admin'
        );
        $driver = $this->createUserWithRole(
            'Driver',
            'driver.employee.routes@example.com',
            'Route Test Driver'
        );

        foreach ([$admin, $driver] as $user) {
            $this->withHeaders($this->headers($user))
                ->getJson('/api/v1/employee/routes')
                ->assertForbidden()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'You do not have permission to access this resource.',
                    'errors' => null,
                    'data' => null,
                ]);
        }
    }

    public function test_employee_routes_returns_empty_list_when_no_active_routes_exist(): void
    {
        $employee = $this->createUserWithRole(
            'Employee',
            'employee.no.active.routes@example.com',
            'No Route Employee'
        );

        $inactiveRoute = $this->createRoute(
            'VJA003',
            'Only Inactive Route',
            'Vijayawada',
            'Guntur',
            'Inactive'
        );
        $this->attachStop($inactiveRoute, 'Inactive Stop', 'Vijayawada', 1, true, true);

        $this->withHeaders($this->headers($employee))
            ->getJson('/api/v1/employee/routes')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Available routes fetched successfully',
                'errors' => null,
                'data' => [],
            ]);
    }
}
