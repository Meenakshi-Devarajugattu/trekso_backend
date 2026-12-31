<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Route as RouteModel;
use App\Models\RouteStop;
use App\Models\Stop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StopManagementTest extends TestCase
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
        return $this->createUserWithRole('Transport Admin', 'admin.stops@example.com', 'Stop Admin');
    }

    private function headers(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('stop-management-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    private function createRoute(
        string $code = 'RTE-STOP-01',
        string $name = 'Stop Test Route',
        string $start = 'Vijayawada',
        string $end = 'Guntur'
    ): RouteModel {
        return RouteModel::create([
            'route_name' => $name,
            'route_code' => $code,
            'description' => 'Stop management test route',
            'start_location' => $start,
            'end_location' => $end,
            'route_status' => 'Active',
        ]);
    }

    private function addStop(User $admin, int $routeId, array $payload)
    {
        return $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes/' . $routeId . '/stops', $payload);
    }

    public function test_admin_can_add_list_rearrange_update_and_remove_route_stops(): void
    {
        $admin = $this->createAdmin();
        $route = $this->createRoute();

        $response = $this->withHeaders($this->headers($admin))
            ->postJson('/api/v1/admin/routes/' . $route->id . '/stops', [
                'stops' => [
                    [
                        'stop_name' => 'Vijayawada Bus Stand',
                        'location' => 'Vijayawada',
                        'stop_order' => 1,
                        'pickup_available' => true,
                        'drop_available' => true,
                        'arrival_time' => '08:00:00',
                    ],
                    [
                        'stop_name' => 'Benz Circle',
                        'location' => 'Vijayawada',
                        'stop_order' => 2,
                        'pickup_available' => true,
                        'drop_available' => true,
                        'arrival_time' => '08:15:00',
                    ],
                    [
                        'stop_name' => 'Ramavarappadu',
                        'location' => 'Vijayawada',
                        'stop_order' => 3,
                        'pickup_available' => true,
                        'drop_available' => true,
                        'arrival_time' => '08:30:00',
                    ],
                    [
                        'stop_name' => 'College',
                        'location' => 'Guntur',
                        'stop_order' => 4,
                        'pickup_available' => false,
                        'drop_available' => true,
                        'arrival_time' => '09:00:00',
                    ],
                ],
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
            ->assertJsonPath('data.0.pickup_available', true)
            ->assertJsonPath('data.0.drop_available', true)
            ->assertJsonPath('data.3.stop_name', 'College')
            ->assertJsonPath('data.3.stop_order', 4)
            ->assertJsonPath('data.3.pickup_available', false)
            ->assertJsonPath('data.3.drop_available', true);

        $this->assertDatabaseCount('stops', 4);
        $this->assertDatabaseCount('route_stops', 4);

        $listResponse = $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/routes/' . $route->id . '/stops');

        $listResponse->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Route stops retrieved successfully.',
                'errors' => null,
            ])
            ->assertJsonPath('data.0.stop_order', 1)
            ->assertJsonPath('data.1.stop_order', 2)
            ->assertJsonPath('data.2.stop_order', 3)
            ->assertJsonPath('data.3.stop_order', 4)
            ->assertJsonPath('data.3.pickup_available', false)
            ->assertJsonPath('data.3.drop_available', true);

        $routeStops = collect($listResponse->json('data'))->keyBy('stop_name');
        $vijayawadaStopId = $routeStops['Vijayawada Bus Stand']['stop_id'];
        $ramavarappaduRouteStopId = $routeStops['Ramavarappadu']['route_stop_id'];

        // Move stop order 1 to order 3; other stops shift correctly without duplicates.
        $this->withHeaders($this->headers($admin))
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $vijayawadaStopId, [
                'stop_order' => 3,
                'pickup_available' => true,
                'drop_available' => true,
            ])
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

        $reordered = $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/routes/' . $route->id . '/stops')
            ->assertOk();

        $orderedStops = $reordered->json('data');
        $this->assertSame(
            ['Benz Circle', 'Ramavarappadu', 'Vijayawada Bus Stand', 'College'],
            array_column($orderedStops, 'stop_name')
        );
        $this->assertSame([1, 2, 3, 4], array_column($orderedStops, 'stop_order'));
        $this->assertSame(1, RouteStop::where('route_id', $route->id)->where('stop_order', 1)->count());
        $this->assertSame(1, RouteStop::where('route_id', $route->id)->where('stop_order', 2)->count());
        $this->assertSame(1, RouteStop::where('route_id', $route->id)->where('stop_order', 3)->count());
        $this->assertSame(1, RouteStop::where('route_id', $route->id)->where('stop_order', 4)->count());

        $collegeStopId = $routeStops['College']['stop_id'];

        // Update stop details and availability flags.
        $this->withHeaders($this->headers($admin))
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $collegeStopId, [
                'stop_name' => 'College Gate',
                'location' => 'Guntur Main Road',
                'pickup_available' => true,
                'drop_available' => true,
                'arrival_time' => '09:05:00',
            ])
            ->assertOk()
            ->assertJsonPath('data.stop_name', 'College Gate')
            ->assertJsonPath('data.location', 'Guntur Main Road')
            ->assertJsonPath('data.pickup_available', true)
            ->assertJsonPath('data.drop_available', true)
            ->assertJsonPath('data.arrival_time', '09:05:00');

        $this->assertDatabaseHas('stops', [
            'id' => $collegeStopId,
            'stop_name' => 'College Gate',
            'location' => 'Guntur Main Road',
        ]);

        // Remove a stop from the route; remaining stop orders renumber to 1..3.
        $this->withHeaders($this->headers($admin))
            ->deleteJson(
                '/api/v1/admin/routes/' . $route->id . '/stops/' .
                $routeStops['Ramavarappadu']['stop_id']
            )
            ->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Stop removed from route successfully.',
                'errors' => null,
                'data' => null,
            ]);

        $this->assertDatabaseMissing('route_stops', [
            'id' => $ramavarappaduRouteStopId,
            'route_id' => $route->id,
        ]);
        $this->assertDatabaseHas('stops', [
            'id' => $routeStops['Ramavarappadu']['stop_id'],
            'stop_name' => 'Ramavarappadu',
        ]);

        $afterDelete = $this->withHeaders($this->headers($admin))
            ->getJson('/api/v1/admin/routes/' . $route->id . '/stops')
            ->assertOk()
            ->json('data');

        $this->assertSame(
            ['Benz Circle', 'Vijayawada Bus Stand', 'College Gate'],
            array_column($afterDelete, 'stop_name')
        );
        $this->assertSame([1, 2, 3], array_column($afterDelete, 'stop_order'));
    }

    public function test_add_stop_validates_duplicate_stop_order_positive_order_and_required_fields(): void
    {
        $admin = $this->createAdmin();
        $route = $this->createRoute();

        $created = $this->addStop($admin, $route->id, [
            'stop_name' => 'Vijayawada Bus Stand',
            'location' => 'Vijayawada',
            'stop_order' => 1,
            'pickup_available' => true,
            'drop_available' => true,
        ])->assertCreated();

        $stopId = $created->json('data.stop_id');

        $this->addStop($admin, $route->id, [
            'stop_name' => 'Benz Circle',
            'location' => 'Vijayawada',
            'stop_order' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_order']);

        $this->addStop($admin, $route->id, [
            'stop_name' => 'vijayawada bus stand',
            'location' => 'Vijayawada',
            'stop_order' => 2,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_name']);

        $this->addStop($admin, $route->id, [
            'stop_id' => $stopId,
            'stop_order' => 2,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_id']);

        foreach ([0, -1, 'abc'] as $invalidOrder) {
            $this->addStop($admin, $route->id, [
                'stop_name' => 'Invalid Order Stop ' . $invalidOrder,
                'location' => 'Vijayawada',
                'stop_order' => $invalidOrder,
            ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['stop_order']);
        }

        $this->addStop($admin, $route->id, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_name', 'location', 'stop_order']);

        $this->addStop($admin, $route->id, [
            'stop_name' => '   ',
            'location' => '   ',
            'stop_order' => 2,
            'pickup_available' => 'maybe',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_name', 'location', 'pickup_available']);

        $this->addStop($admin, $route->id, [
            'stops' => [
                [
                    'stop_name' => 'Bulk Stop A',
                    'location' => 'Vijayawada',
                    'stop_order' => 2,
                    'pickup_available' => true,
                    'drop_available' => true,
                ],
                [
                    'stop_name' => 'bulk stop a',
                    'location' => 'Vijayawada',
                    'stop_order' => 2,
                    'pickup_available' => true,
                    'drop_available' => true,
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stops.1.stop_name', 'stops.1.stop_order']);

        $this->assertDatabaseCount('route_stops', 1);
    }

    public function test_update_and_delete_validate_route_stop_membership_order_and_duplicates(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->headers($admin);
        $route = $this->createRoute('RTE-STOP-02', 'Membership Route');
        $otherRoute = $this->createRoute('RTE-STOP-03', 'Other Route', 'Guntur', 'Tenali');

        $first = $this->addStop($admin, $route->id, [
            'stop_name' => 'Stop One',
            'location' => 'Vijayawada',
            'stop_order' => 1,
        ])->assertCreated();

        $second = $this->addStop($admin, $route->id, [
            'stop_name' => 'Stop Two',
            'location' => 'Vijayawada',
            'stop_order' => 2,
        ])->assertCreated();

        $firstStopId = $first->json('data.stop_id');
        $secondStopId = $second->json('data.stop_id');

        // Stop exists on route, but not on otherRoute.
        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $otherRoute->id . '/stops/' . $firstStopId, [
                'stop_order' => 1,
            ])
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Stop not found on this route.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/admin/routes/' . $otherRoute->id . '/stops/' . $firstStopId)
            ->assertNotFound()
            ->assertJsonPath('message', 'Stop not found on this route.');

        foreach (['999999', 'abc', '0'] as $invalidId) {
            $this->withHeaders($headers)
                ->putJson('/api/v1/admin/routes/' . $invalidId . '/stops/' . $firstStopId, [
                    'stop_order' => 1,
                ])
                ->assertNotFound()
                ->assertJsonPath('message', 'Route not found.');

            $this->withHeaders($headers)
                ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $invalidId, [
                    'stop_order' => 1,
                ])
                ->assertNotFound()
                ->assertJsonPath('message', 'Stop not found on this route.');
        }

        // Duplicate stop name on the same route is rejected.
        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $secondStopId, [
                'stop_name' => 'stop one',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_name']);

        // Stop order greater than route stop count is rejected for reorder.
        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $firstStopId, [
                'stop_order' => 3,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_order']);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $firstStopId, [
                'stop_order' => 0,
                'pickup_available' => 'maybe',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['stop_order', 'pickup_available']);

        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $firstStopId, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fields']);

        // Valid swap: move second stop to order 1.
        $this->withHeaders($headers)
            ->putJson('/api/v1/admin/routes/' . $route->id . '/stops/' . $secondStopId, [
                'stop_order' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.stop_name', 'Stop Two')
            ->assertJsonPath('data.stop_order', 1);

        $ordered = $this->withHeaders($headers)
            ->getJson('/api/v1/admin/routes/' . $route->id . '/stops')
            ->assertOk()
            ->json('data');

        $this->assertSame(['Stop Two', 'Stop One'], array_column($ordered, 'stop_name'));
        $this->assertSame([1, 2], array_column($ordered, 'stop_order'));
    }

    public function test_add_stop_requires_a_route_with_valid_starting_and_destination_points(): void
    {
        $admin = $this->createAdmin();
        $route = $this->createRoute('RTE-STOP-04', 'Invalid Endpoint Route', 'Vijayawada', 'Vijayawada');

        $this->addStop($admin, $route->id, [
            'stop_name' => 'Stop On Invalid Route',
            'location' => 'Vijayawada',
            'stop_order' => 1,
        ])
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => [
                    'route' => ['Route must have valid starting and destination points.'],
                ],
                'data' => null,
            ]);

        $this->assertDatabaseCount('stops', 0);
    }
}
