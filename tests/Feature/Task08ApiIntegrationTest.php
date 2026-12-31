<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as RouteModel;
use App\Models\Stop;
use App\Models\RouteStop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task 08 - API integration and testing scenarios for route, stop and employee access.
 */
class Task08ApiIntegrationTest extends TestCase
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

    private function createAdmin(): User
    {
        return $this->createUserWithRole(
            'Transport Admin',
            'task08.admin@example.com',
            'Task 08 Admin'
        );
    }

    private function createEmployee(): User
    {
        return $this->createUserWithRole(
            'Employee',
            'task08.employee@example.com',
            'Task 08 Employee'
        );
    }

    private function headers(User $user): array
    {
        // Clear cached guard state when a single test switches between admin and employee tokens.
        $this->app['auth']->forgetGuards();

        return [
            'Authorization' => 'Bearer ' . $user->createToken('task08-integration-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function routePayload(
        string $routeCode = 'T08-RTE-01',
        string $routeName = 'Task 08 Vijayawada to Guntur',
        string $status = 'active'
    ): array {
        return [
            'route_name' => $routeName,
            'route_code' => $routeCode,
            'description' => 'Task 08 integration test route',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'total_distance' => 35.5,
            'estimated_duration' => 60,
            'status' => $status,
        ];
    }

    private function createRouteViaApi(
        User $admin,
        string $routeCode = 'T08-RTE-01',
        string $routeName = 'Task 08 Vijayawada to Guntur',
        string $status = 'active'
    ): int {
        $response = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes', $this->routePayload($routeCode, $routeName, $status));

        $response->assertCreated();

        return (int) $response->json('data.id');
    }

    private function stopPayload(
        string $name,
        int $order,
        string $location = 'Vijayawada',
        bool $pickupAvailable = true,
        bool $dropAvailable = true
    ): array {
        return [
            'stop_name' => $name,
            'location' => $location,
            'stop_order' => $order,
            'pickup_available' => $pickupAvailable,
            'drop_available' => $dropAvailable,
        ];
    }

    private function addStopsViaApi(User $admin, int $routeId, array $stops)
    {
        return $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes/' . $routeId . '/stops', ['stops' => $stops]);
    }

    public function test_01_create_a_new_route(): void
    {
        $admin = $this->createAdmin();

        $response = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes', $this->routePayload('T08-NEW-01', 'Task 08 New Route'));

        $response->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Route created successfully.',
                'errors' => null,
                'data' => [
                    'route_name' => 'Task 08 New Route',
                    'route_code' => 'T08-NEW-01',
                    'start_location' => 'Vijayawada',
                    'end_location' => 'Guntur',
                    'status' => 'active',
                ],
            ]);

        $this->assertDatabaseHas('routes', [
            'id' => $response->json('data.id'),
            'route_name' => 'Task 08 New Route',
            'route_code' => 'T08-NEW-01',
            'route_status' => 'Active',
        ]);
    }

    public function test_02_create_another_route_using_existing_route_code_returns_422(): void
    {
        $admin = $this->createAdmin();
        $this->createRouteViaApi($admin, 'T08-DUP-01', 'Task 08 First Route');

        $response = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes', $this->routePayload('T08-DUP-01', 'Task 08 Duplicate Code Route'));

        $response->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'data' => null,
            ])
            ->assertJsonValidationErrors(['route_code']);

        $this->assertSame(1, RouteModel::count());
    }

    public function test_03_add_multiple_stops_to_a_route(): void
    {
        $admin = $this->createAdmin();
        $routeId = $this->createRouteViaApi($admin);

        $response = $this->addStopsViaApi($admin, $routeId, [
            $this->stopPayload('Vijayawada Bus Stand', 1, 'Vijayawada', true, true),
            $this->stopPayload('Benz Circle', 2, 'Vijayawada', true, true),
            $this->stopPayload('Ramavarappadu', 3, 'Vijayawada', true, false),
            $this->stopPayload('College', 4, 'Guntur', false, true),
        ]);

        $response->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Stops added to route successfully.',
                'errors' => null,
            ])
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.stop_name', 'Vijayawada Bus Stand')
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.1.stop_name', 'Benz Circle')
            ->assertJsonPath('data.1.stop_order', 2)
            ->assertJsonPath('data.2.stop_name', 'Ramavarappadu')
            ->assertJsonPath('data.2.stop_order', 3)
            ->assertJsonPath('data.2.drop_available', false)
            ->assertJsonPath('data.3.stop_name', 'College')
            ->assertJsonPath('data.3.stop_order', 4)
            ->assertJsonPath('data.3.pickup_available', false);

        $this->assertDatabaseCount('route_stops', 4);

        $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/routes/' . $routeId . '/stops')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.3.stop_order', 4);
    }

    public function test_04_try_adding_the_same_stop_twice_returns_422(): void
    {
        $admin = $this->createAdmin();
        $routeId = $this->createRouteViaApi($admin);

        $this->addStopsViaApi($admin, $routeId, [
            $this->stopPayload('Vijayawada Bus Stand', 1),
        ])->assertCreated();

        $duplicateResponse = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes/' . $routeId . '/stops', $this->stopPayload('Vijayawada Bus Stand', 2));

        $duplicateResponse->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'data' => null,
            ])
            ->assertJsonValidationErrors(['stop_name']);

        $this->assertSame(1, RouteStop::where('route_id', $routeId)->count());
    }

    public function test_05_try_adding_two_stops_with_the_same_order_returns_422(): void
    {
        $admin = $this->createAdmin();
        $routeId = $this->createRouteViaApi($admin);

        $this->addStopsViaApi($admin, $routeId, [
            $this->stopPayload('Vijayawada Bus Stand', 1),
        ])->assertCreated();

        $duplicateOrderResponse = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes/' . $routeId . '/stops', $this->stopPayload('Benz Circle', 1));

        $duplicateOrderResponse->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'data' => null,
            ])
            ->assertJsonValidationErrors(['stop_order']);

        $this->assertSame(1, RouteStop::where('route_id', $routeId)->count());
        $this->assertSame(1, RouteStop::where('route_id', $routeId)->where('stop_order', 1)->count());

        // Also verify two new stops submitted together with the same order are rejected.
        $bulkDuplicateOrderResponse = $this->addStopsViaApi($admin, $routeId, [
            $this->stopPayload('Bulk Duplicate Order Stop A', 2),
            $this->stopPayload('Bulk Duplicate Order Stop B', 2),
        ]);

        $bulkDuplicateOrderResponse->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'data' => null,
            ])
            ->assertJsonValidationErrors(['stops.1.stop_order']);

        $this->assertSame(1, RouteStop::where('route_id', $routeId)->count());
    }

    public function test_06_update_a_stop_sequence_reorders_and_renumbers_stops(): void
    {
        $admin = $this->createAdmin();
        $routeId = $this->createRouteViaApi($admin);

        $addResponse = $this->addStopsViaApi($admin, $routeId, [
            $this->stopPayload('Vijayawada Bus Stand', 1),
            $this->stopPayload('Benz Circle', 2),
            $this->stopPayload('Ramavarappadu', 3),
            $this->stopPayload('College', 4, 'Guntur'),
        ]);
        $addResponse->assertCreated();

        $vijayawadaStopId = (int) $addResponse->json('data.0.stop_id');

        $this->withHeaders($this->headers($admin))
            ->putJson(
                '/api/v1/admin/routes/' . $routeId . '/stops/' . $vijayawadaStopId,
                ['stop_order' => 3]
            )
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Route stop updated successfully.',
                'errors' => null,
                'data' => [
                    'stop_id' => $vijayawadaStopId,
                    'stop_name' => 'Vijayawada Bus Stand',
                    'stop_order' => 3,
                ],
            ]);

        $orderedResponse = $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/routes/' . $routeId . '/stops')
            ->assertOk();

        $this->assertSame(
            ['Benz Circle', 'Ramavarappadu', 'Vijayawada Bus Stand', 'College'],
            array_column($orderedResponse->json('data'), 'stop_name')
        );
        $this->assertSame([1, 2, 3, 4], array_column($orderedResponse->json('data'), 'stop_order'));
    }

    public function test_07_change_a_route_from_active_to_inactive(): void
    {
        $admin = $this->createAdmin();
        $routeId = $this->createRouteViaApi($admin);

        $this->withHeaders($this->headers($admin))
            ->patchJson('/api/v1/admin/routes/' . $routeId . '/status', ['status' => 'inactive'])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Route status updated successfully.',
                'errors' => null,
                'data' => [
                    'id' => $routeId,
                    'status' => 'inactive',
                    'route_status' => 'Inactive',
                ],
            ]);

        $this->assertDatabaseHas('routes', [
            'id' => $routeId,
            'route_status' => 'Inactive',
        ]);
    }

    public function test_08_inactive_routes_are_not_returned_to_employees(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();

        $activeRouteId = $this->createRouteViaApi($admin, 'T08-ACT-01', 'Task 08 Active Route');
        $this->addStopsViaApi($admin, $activeRouteId, [
            $this->stopPayload('Active Stop 1', 1),
            $this->stopPayload('Active Stop 2', 2),
        ])->assertCreated();

        $inactiveRouteId = $this->createRouteViaApi(
            $admin,
            'T08-INA-01',
            'Task 08 Inactive Route',
            'inactive'
        );
        $this->addStopsViaApi($admin, $inactiveRouteId, [
            $this->stopPayload('Inactive Stop 1', 1),
        ])->assertCreated();

        $response = $this->withHeaders($this->headers($employee))
            ->getJson('/api/v1/employee/routes')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Available routes fetched successfully',
                'errors' => null,
            ])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $activeRouteId)
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonMissing(['id' => $inactiveRouteId])
            ->assertJsonMissing(['route_name' => 'Task 08 Inactive Route']);

        $this->assertSame('active', $response->json('data.0.status'));
    }

    public function test_09_employees_cannot_access_admin_route_management_apis(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();
        $routeId = $this->createRouteViaApi($admin);
        $employeeHeaders = $this->headers($employee);

        $requests = [
            ['GET', '/api/v1/admin/routes', []],
            ['POST', '/api/v1/admin/routes', $this->routePayload('T08-EMP-01', 'Employee Forbidden Route')],
            ['PUT', '/api/v1/admin/routes/' . $routeId, ['route_name' => 'Employee Update Attempt']],
            ['PATCH', '/api/v1/admin/routes/' . $routeId . '/status', ['status' => 'inactive']],
            ['GET', '/api/v1/admin/routes/' . $routeId . '/stops', []],
            ['POST', '/api/v1/admin/routes/' . $routeId . '/stops', $this->stopPayload('Forbidden Stop', 1)],
        ];

        foreach ($requests as [$method, $uri, $payload]) {
            $this->withHeaders($employeeHeaders)
                ->json($method, $uri, $payload)
                ->assertForbidden()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'You do not have permission to access this resource.',
                    'errors' => null,
                    'data' => null,
                ]);
        }

        $this->assertDatabaseMissing('routes', [
            'route_code' => 'T08-EMP-01',
        ]);
        $this->assertDatabaseMissing('stops', [
            'stop_name' => 'Forbidden Stop',
        ]);
    }

    public function test_10_employee_route_list_displays_stops_in_the_correct_order(): void
    {
        $admin = $this->createAdmin();
        $employee = $this->createEmployee();
        $routeId = $this->createRouteViaApi($admin, 'T08-ORD-01', 'Task 08 Ordered Route');

        // Deliberately submit stops out of sequence; employee API must sort by stop_order.
        $this->addStopsViaApi($admin, $routeId, [
            $this->stopPayload('Ramavarappadu', 3, 'Vijayawada', true, false),
            $this->stopPayload('Vijayawada Bus Stand', 1, 'Vijayawada', true, true),
            $this->stopPayload('College', 4, 'Guntur', false, true),
            $this->stopPayload('Benz Circle', 2, 'Vijayawada', true, true),
        ])->assertCreated();

        $response = $this->withHeaders($this->headers($employee))
            ->getJson('/api/v1/employee/routes')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Available routes fetched successfully',
                'errors' => null,
            ])
            ->assertJsonPath('data.0.id', $routeId)
            ->assertJsonPath('data.0.route_name', 'Task 08 Ordered Route')
            ->assertJsonPath('data.0.route_code', 'T08-ORD-01')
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
            ->assertJsonPath('data.0.stops.2.stop_name', 'Ramavarappadu')
            ->assertJsonPath('data.0.stops.2.stop_order', 3)
            ->assertJsonPath('data.0.stops.2.is_pickup_point', true)
            ->assertJsonPath('data.0.stops.2.is_drop_point', false)
            ->assertJsonPath('data.0.stops.3.stop_name', 'College')
            ->assertJsonPath('data.0.stops.3.stop_order', 4)
            ->assertJsonPath('data.0.stops.3.is_pickup_point', false)
            ->assertJsonPath('data.0.stops.3.is_drop_point', true);

        $stops = $response->json('data.0.stops');
        $this->assertSame(
            ['Vijayawada Bus Stand', 'Benz Circle', 'Ramavarappadu', 'College'],
            array_column($stops, 'stop_name')
        );
        $this->assertSame([1, 2, 3, 4], array_column($stops, 'stop_order'));
    }
}
