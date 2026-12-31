<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as RouteModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteManagementTest extends TestCase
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
        return $this->createUserWithRole('Transport Admin', 'admin.routes@example.com', 'Route Admin');
    }

    private function headers(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('route-management-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createRoute(string $code = 'RTE-TEST-01', string $name = 'Route Test One'): RouteModel
    {
        return RouteModel::create([
            'route_name' => $name,
            'route_code' => $code,
            'description' => 'Test route description',
            'start_location' => 'Vijayawada',
            'end_location' => 'Guntur',
            'total_distance' => 35.50,
            'estimated_duration' => 60,
            'route_status' => 'Active',
        ]);
    }

    public function test_admin_can_create_list_and_view_routes(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);

        $createResponse = $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [
                'route_name' => 'Vijayawada to Tenali Express',
                'route_code' => 'rte-vja-tnl',
                'description' => 'Daily express service via Mangalagiri.',
                'start_location' => 'Vijayawada',
                'end_location' => 'Tenali',
                'total_distance' => 45.5,
                'estimated_duration' => 75,
                'status' => 'active',
            ]);

        $createResponse->assertCreated()
            ->assertJson([
                'success' => true,
                'message' => 'Route created successfully.',
                'errors' => null,
                'data' => [
                    'route_name' => 'Vijayawada to Tenali Express',
                    'route_code' => 'RTE-VJA-TNL',
                    'description' => 'Daily express service via Mangalagiri.',
                    'start_location' => 'Vijayawada',
                    'end_location' => 'Tenali',
                    'starting_point' => 'Vijayawada',
                    'destination' => 'Tenali',
                    'status' => 'active',
                    'route_status' => 'Active',
                    'stops_count' => 0,
                    'trips_count' => 0,
                ],
            ]);

        $routeId = $createResponse->json('data.id');

        $this->assertDatabaseHas('routes', [
            'id' => $routeId,
            'route_name' => 'Vijayawada to Tenali Express',
            'route_code' => 'RTE-VJA-TNL',
            'start_location' => 'Vijayawada',
            'end_location' => 'Tenali',
            'route_status' => 'Active',
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/routes')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Routes retrieved successfully.',
                'errors' => null,
            ])
            ->assertJsonPath('data.0.id', $routeId)
            ->assertJsonPath('data.0.route_code', 'RTE-VJA-TNL')
            ->assertJsonPath('data.0.status', 'active');

        $this->withHeaders($headers)
            ->getJson('/api/v1/admin/routes/' . $routeId)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Route details retrieved successfully.',
                'errors' => null,
                'data' => [
                    'id' => $routeId,
                    'route_name' => 'Vijayawada to Tenali Express',
                    'route_code' => 'RTE-VJA-TNL',
                    'start_location' => 'Vijayawada',
                    'end_location' => 'Tenali',
                    'starting_point' => 'Vijayawada',
                    'destination' => 'Tenali',
                    'status' => 'active',
                    'route_status' => 'Active',
                ],
            ]);
    }

    public function test_create_route_accepts_starting_point_destination_aliases_and_defaults_active(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes', [
                'route_name' => 'Guntur to Amaravati Express',
                'route_code' => 'RTE-GNT-AMR',
                'starting_point' => 'Guntur',
                'destination' => 'Amaravati',
            ])
            ->assertCreated()
            ->assertJsonPath('data.start_location', 'Guntur')
            ->assertJsonPath('data.end_location', 'Amaravati')
            ->assertJsonPath('data.starting_point', 'Guntur')
            ->assertJsonPath('data.destination', 'Amaravati')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.route_status', 'Active');
    }

    public function test_create_route_validation_rejects_empty_invalid_and_duplicate_data(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [])
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'data' => null,
            ])
            ->assertJsonValidationErrors([
                'route_name',
                'route_code',
                'start_location',
                'end_location',
            ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [
                'route_name' => '   ',
                'route_code' => '   ',
                'start_location' => '   ',
                'end_location' => '   ',
                'status' => 'archived',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'route_name',
                'route_code',
                'start_location',
                'end_location',
                'status',
            ]);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [
                'route_name' => 'Same Point Route',
                'route_code' => 'RTE-SAME-POINT',
                'start_location' => 'Vijayawada',
                'end_location' => 'vijayawada',
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Validation failed.')
            ->assertJsonValidationErrors(['end_location']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [
                'route_name' => 'Vijayawada to Guntur Express',
                'route_code' => 'RTE-VJA-GNT',
                'start_location' => 'Vijayawada',
                'end_location' => 'Guntur',
                'status' => 'active',
            ])
            ->assertCreated();

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [
                'route_name' => 'Another Route Name',
                'route_code' => 'rte-vja-gnt',
                'start_location' => 'Vijayawada',
                'end_location' => 'Guntur',
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['route_code']);

        $this->withHeaders($headers)
            ->postJson('/api/v1/admin/routes', [
                'route_name' => 'Vijayawada to Guntur Express',
                'route_code' => 'RTE-ANOTHER',
                'start_location' => 'Vijayawada',
                'end_location' => 'Guntur',
                'status' => 'active',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['route_name']);

        $this->assertSame(1, RouteModel::count());
    }

    public function test_admin_can_update_route_and_update_validates_id_and_duplicates(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);
        $route = $this->createRoute('RTE-UPD-01', 'Route To Update');
        $otherRoute = $this->createRoute('RTE-UPD-02', 'Other Existing Route');

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id, [
                'route_name' => 'Route Updated Successfully',
                'route_code' => 'rte-upd-99',
                'description' => 'Updated description.',
                'start_location' => 'Vijayawada',
                'end_location' => 'Machilipatnam',
                'total_distance' => 80.25,
                'estimated_duration' => 120,
                'status' => 'inactive',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Route updated successfully.',
                'errors' => null,
                'data' => [
                    'id' => $route->id,
                    'route_name' => 'Route Updated Successfully',
                    'route_code' => 'RTE-UPD-99',
                    'description' => 'Updated description.',
                    'start_location' => 'Vijayawada',
                    'end_location' => 'Machilipatnam',
                    'starting_point' => 'Vijayawada',
                    'destination' => 'Machilipatnam',
                    'status' => 'inactive',
                    'route_status' => 'Inactive',
                ],
            ]);

        $this->assertDatabaseHas('routes', [
            'id' => $route->id,
            'route_name' => 'Route Updated Successfully',
            'route_code' => 'RTE-UPD-99',
            'start_location' => 'Vijayawada',
            'end_location' => 'Machilipatnam',
            'route_status' => 'Inactive',
        ]);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id, [
                'route_code' => $otherRoute->route_code,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['route_code']);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id, [
                'route_name' => $otherRoute->route_name,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['route_name']);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id, [
                'route_name' => '   ',
                'route_code' => '   ',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['route_name', 'route_code']);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id, [
                'end_location' => 'Vijayawada',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_location']);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields']);

        foreach (['999999', 'abc', '0'] as $invalidId) {
            $this->withHeaders($headers)
                ->putJson('/api/v1/admin/routes/' . $invalidId, [
                    'route_name' => 'Should Not Update',
                ])
                ->assertNotFound()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Route not found.',
                    'errors' => null,
                    'data' => null,
                ]);
        }
    }

    public function test_admin_can_activate_and_deactivate_route_status(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);
        $route = $this->createRoute('RTE-STATUS-01', 'Route Status Test');

        $this->withHeaders($headers)
            ->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
                'status' => 'inactive',
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Route status updated successfully.',
                'errors' => null,
                'data' => [
                    'id' => $route->id,
                    'status' => 'inactive',
                    'route_status' => 'Inactive',
                ],
            ]);

        $this->assertDatabaseHas('routes', [
            'id' => $route->id,
            'route_status' => 'Inactive',
        ]);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
                'route_status' => 'Active',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.route_status', 'Active');

        $this->withHeaders($headers)
            ->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->withHeaders($headers)
            ->patchJson('/api/v1/admin/routes/' . $route->id . '/status', [
                'status' => 'maintenance',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        foreach (['999999', 'abc', '0'] as $invalidId) {
            $this->withHeaders($headers)
                ->patchJson('/api/v1/admin/routes/' . $invalidId . '/status', [
                    'status' => 'inactive',
                ])
                ->assertNotFound()
                ->assertExactJson([
                    'success' => false,
                    'message' => 'Route not found.',
                    'errors' => null,
                    'data' => null,
                ]);
        }
    }
}
