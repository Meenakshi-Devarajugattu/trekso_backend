<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class EmployeeProfileTest extends TestCase
{
    use RefreshDatabase;

    private function createEmployee(array $userOverrides = [], array $employeeOverrides = []): User
    {
        $employeeRole = Role::firstOrCreate(
            ['name' => 'Employee'],
            ['description' => 'Employee who books bus seats and views trips']
        );

        $user = User::create(array_merge([
            'name' => 'Employee Test 02',
            'email' => 'employee02.test@example.com',
            'phone' => '9876543210',
            'password' => 'Password@123',
        ], $userOverrides));

        $user->roles()->attach($employeeRole->id);

        Employee::create(array_merge([
            'user_id' => $user->id,
            'employee_code' => 'EMP002',
            'department' => 'Technology',
            'designation' => 'Software Developer',
            'office_location' => 'Vijayawada',
            'address' => 'Vijayawada, Andhra Pradesh',
            'joining_date' => '2025-02-01',
        ], $employeeOverrides));

        return $user;
    }

    private function bearerHeaders(User $user): array
    {
        return [
            'Authorization' => 'Bearer ' . $user->createToken('employee-profile-test')->plainTextToken,
            'Accept' => 'application/json',
        ];
    }

    public function test_employee_can_retrieve_own_profile_using_authenticated_identity(): void
    {
        $employeeUser = $this->createEmployee();
        $otherUser = $this->createEmployee(
            ['name' => 'Other Employee', 'email' => 'other.employee@example.com'],
            ['employee_code' => 'EMP999', 'department' => 'Finance']
        );

        $response = $this->withHeaders($this->bearerHeaders($employeeUser))
            ->getJson(
                '/api/v1/employee/profile'
                . '?employee_id=' . $otherUser->employee->id
                . '&user_id=' . $otherUser->id
            );

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Employee profile retrieved successfully.',
                'errors' => null,
                'data' => [
                    'id' => $employeeUser->employee->id,
                    'employee_code' => 'EMP002',
                    'full_name' => 'Employee Test 02',
                    'email' => 'employee02.test@example.com',
                    'phone' => '9876543210',
                    'address' => 'Vijayawada, Andhra Pradesh',
                    'department' => 'Technology',
                    'designation' => 'Software Developer',
                    'office_location' => 'Vijayawada',
                    'joining_date' => '2025-02-01',
                ],
            ])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.status')
            ->assertJsonMissingPath('data.roles')
            ->assertJsonMissingPath('data.access_token');
    }

    public function test_employee_profile_requires_authentication(): void
    {
        $this->getJson('/api/v1/employee/profile')
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'errors' => null,
                'data' => null,
            ]);

        $this->putJson('/api/v1/employee/profile', ['phone' => '9123456789'])
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => 'Unauthenticated.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_non_employee_cannot_access_employee_profile_endpoints(): void
    {
        $driverRole = Role::firstOrCreate(
            ['name' => 'Driver'],
            ['description' => 'Driver who manages assigned bus trips and boarding']
        );

        $driver = User::create([
            'name' => 'Driver User',
            'email' => 'driver@example.com',
            'password' => 'Password@123',
        ]);
        $driver->roles()->attach($driverRole->id);

        $headers = $this->bearerHeaders($driver);

        $this->withHeaders($headers)
            ->getJson('/api/v1/employee/profile')
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->putJson('/api/v1/employee/profile', ['phone' => '9123456789'])
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'You do not have permission to access this resource.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_employee_without_employee_record_receives_not_found(): void
    {
        $employeeRole = Role::firstOrCreate(
            ['name' => 'Employee'],
            ['description' => 'Employee who books bus seats and views trips']
        );

        $user = User::create([
            'name' => 'Unlinked Employee',
            'email' => 'unlinked@example.com',
            'password' => 'Password@123',
        ]);
        $user->roles()->attach($employeeRole->id);

        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)
            ->getJson('/api/v1/employee/profile')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Employee profile not found.',
                'errors' => null,
                'data' => null,
            ]);

        $this->withHeaders($headers)
            ->putJson('/api/v1/employee/profile', ['phone' => '9123456789'])
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Employee profile not found.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_employee_can_update_permitted_profile_fields(): void
    {
        $user = $this->createEmployee();

        $response = $this->withHeaders($this->bearerHeaders($user))
            ->putJson('/api/v1/employee/profile', [
                'phone' => '9123456789',
                'address' => 'Hyderabad, Telangana',
                'department' => 'Operations',
            ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'message' => 'Employee profile updated successfully.',
                'errors' => null,
                'data' => [
                    'id' => $user->employee->id,
                    'employee_code' => 'EMP002',
                    'full_name' => 'Employee Test 02',
                    'email' => 'employee02.test@example.com',
                    'phone' => '9123456789',
                    'address' => 'Hyderabad, Telangana',
                    'department' => 'Operations',
                    'designation' => 'Software Developer',
                    'office_location' => 'Vijayawada',
                    'joining_date' => '2025-02-01',
                ],
            ])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.access_token');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '9123456789',
        ]);

        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'address' => 'Hyderabad, Telangana',
            'department' => 'Operations',
            'designation' => 'Software Developer',
        ]);
    }

    public function test_employee_can_clear_nullable_profile_fields(): void
    {
        $user = $this->createEmployee();

        $this->withHeaders($this->bearerHeaders($user))
            ->putJson('/api/v1/employee/profile', [
                'address' => null,
                'department' => null,
            ])
            ->assertOk()
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.phone', '9876543210');

        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'address' => null,
            'department' => null,
        ]);
    }

    public function test_employee_can_update_fields_at_maximum_lengths(): void
    {
        $user = $this->createEmployee();
        $phone = str_repeat('9', 15);
        $address = str_repeat('a', 255);
        $department = str_repeat('b', 100);

        $this->withHeaders($this->bearerHeaders($user))
            ->putJson('/api/v1/employee/profile', [
                'phone' => $phone,
                'address' => $address,
                'department' => $department,
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', $phone)
            ->assertJsonPath('data.address', $address)
            ->assertJsonPath('data.department', $department);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => $phone,
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'address' => $address,
            'department' => $department,
        ]);
    }

    public function test_phone_cannot_be_empty_or_null(): void
    {
        $user = $this->createEmployee();
        $headers = $this->bearerHeaders($user);

        foreach (['', null, '   '] as $invalidPhone) {
            $this->withHeaders($headers)
                ->putJson('/api/v1/employee/profile', ['phone' => $invalidPhone])
                ->assertUnprocessable()
                ->assertJson([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'data' => null,
                ])
                ->assertJsonValidationErrors('phone');
        }

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '9876543210',
        ]);
    }

    public function test_phone_cannot_exceed_15_characters(): void
    {
        $user = $this->createEmployee();

        $this->withHeaders($this->bearerHeaders($user))
            ->putJson('/api/v1/employee/profile', ['phone' => str_repeat('9', 16)])
            ->assertUnprocessable()
            ->assertJson([
                'success' => false,
                'message' => 'Validation failed.',
                'data' => null,
            ])
            ->assertJsonValidationErrors('phone');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '9876543210',
        ]);
    }

    public function test_invalid_data_types_fail_validation(): void
    {
        $user = $this->createEmployee();
        $headers = $this->bearerHeaders($user);

        $invalidPayloads = [
            ['phone' => ['9876543210']],
            ['phone' => 9876543210],
            ['address' => ['Line 1']],
            ['address' => 12345],
            ['department' => ['Operations']],
            ['department' => 123],
        ];

        foreach ($invalidPayloads as $payload) {
            $field = array_key_first($payload);

            $this->withHeaders($headers)
                ->putJson('/api/v1/employee/profile', $payload)
                ->assertUnprocessable()
                ->assertJson([
                    'success' => false,
                    'message' => 'Validation failed.',
                    'data' => null,
                ])
                ->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '9876543210',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'address' => 'Vijayawada, Andhra Pradesh',
            'department' => 'Technology',
        ]);
    }

    public function test_address_and_department_length_limits_are_enforced(): void
    {
        $user = $this->createEmployee();
        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)
            ->putJson('/api/v1/employee/profile', ['address' => str_repeat('a', 256)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('address');

        $this->withHeaders($headers)
            ->putJson('/api/v1/employee/profile', ['department' => str_repeat('b', 101)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('department');

        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'address' => 'Vijayawada, Andhra Pradesh',
            'department' => 'Technology',
        ]);
    }

    public function test_employee_cannot_update_restricted_fields(): void
    {
        $user = $this->createEmployee();
        $headers = $this->bearerHeaders($user);

        $restrictedFields = [
            'id' => 999,
            'employee_id' => 999,
            'user_id' => 999,
            'employee_code' => 'HACK001',
            'full_name' => 'Hacked Name',
            'name' => 'Hacked Name',
            'email' => 'hacked@example.com',
            'password' => 'HackedPassword@123',
            'designation' => 'Chief Executive Officer',
            'office_location' => 'Remote',
            'joining_date' => '2020-01-01',
            'role' => 'Transport Admin',
            'roles' => ['Transport Admin'],
            'status' => 'Suspended',
            'salary' => 999999,
        ];

        foreach ($restrictedFields as $field => $value) {
            $this->withHeaders($headers)
                ->putJson('/api/v1/employee/profile', [$field => $value])
                ->assertUnprocessable()
                ->assertJson([
                    'success' => false,
                    'message' => 'Only permitted profile fields can be updated.',
                    'errors' => [
                        'unsupported_fields' => [$field],
                    ],
                    'data' => null,
                ]);
        }

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Employee Test 02',
            'email' => 'employee02.test@example.com',
            'phone' => '9876543210',
        ]);

        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'employee_code' => 'EMP002',
            'department' => 'Technology',
            'designation' => 'Software Developer',
            'office_location' => 'Vijayawada',
            'address' => 'Vijayawada, Andhra Pradesh',
        ]);
    }

    public function test_mixed_allowed_and_restricted_fields_are_rejected_atomically(): void
    {
        $user = $this->createEmployee();

        $this->withHeaders($this->bearerHeaders($user))
            ->putJson('/api/v1/employee/profile', [
                'phone' => '9000000000',
                'address' => 'New Address',
                'designation' => 'Chief Technology Officer',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.unsupported_fields', ['designation']);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '9876543210',
        ]);
        $this->assertDatabaseHas('employees', [
            'id' => $user->employee->id,
            'address' => 'Vijayawada, Andhra Pradesh',
            'designation' => 'Software Developer',
        ]);
    }

    public function test_update_requires_at_least_one_permitted_field(): void
    {
        $user = $this->createEmployee();

        $this->withHeaders($this->bearerHeaders($user))
            ->putJson('/api/v1/employee/profile', [])
            ->assertUnprocessable()
            ->assertExactJson([
                'success' => false,
                'message' => 'Please provide at least one permitted field to update.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_unknown_api_route_returns_consistent_json_404(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Resource not found.',
                'errors' => null,
                'data' => null,
            ]);
    }

    public function test_unhandled_errors_return_generic_json_without_internal_details(): void
    {
        Route::get('/api/v1/_test/server-error', function () {
            throw new RuntimeException('Sensitive database credentials leaked');
        });

        $response = $this->getJson('/api/v1/_test/server-error');

        $response->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'message' => 'An unexpected server error occurred.',
                'errors' => null,
                'data' => null,
            ])
            ->assertDontSee('Sensitive database credentials leaked')
            ->assertDontSee('RuntimeException');
    }
}
