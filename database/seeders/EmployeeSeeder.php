<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();

        $employees = [
            [
                'name' => 'Employee Test 02',
                'email' => 'employee02.test@example.com',
                'employee_code' => 'EMP002',
                'department' => 'Technology',
                'designation' => 'Software Developer',
                'office_location' => 'Vijayawada',
                'joining_date' => '2025-02-01',
            ],
            [
                'name' => 'Employee Test 03',
                'email' => 'employee03.test@example.com',
                'employee_code' => 'EMP003',
                'department' => 'Human Resources',
                'designation' => 'HR Executive',
                'office_location' => 'Vijayawada',
                'joining_date' => '2025-03-01',
            ],
            [
                'name' => 'Employee Test 04',
                'email' => 'employee04.test@example.com',
                'employee_code' => 'EMP004',
                'department' => 'Finance',
                'designation' => 'Accountant',
                'office_location' => 'Guntur',
                'joining_date' => '2025-04-01',
            ],
            [
                'name' => 'Employee Test 05',
                'email' => 'employee05.test@example.com',
                'employee_code' => 'EMP005',
                'department' => 'Operations',
                'designation' => 'Operations Executive',
                'office_location' => 'Guntur',
                'joining_date' => '2025-05-01',
            ],
        ];

        foreach ($employees as $data) {
            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('Password@123'),
                    'status' => 'Active',
                ]
            );

            $roleExists = DB::table('user_roles')
                ->where('user_id', $user->id)
                ->where('role_id', $employeeRole->id)
                ->exists();

            if (!$roleExists) {
                DB::table('user_roles')->insert([
                    'user_id' => $user->id,
                    'role_id' => $employeeRole->id,
                    'created_at' => now(),
                ]);
            }

            Employee::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'employee_code' => $data['employee_code'],
                    'department' => $data['department'],
                    'designation' => $data['designation'],
                    'office_location' => $data['office_location'],
                    'joining_date' => $data['joining_date'],
                ]
            );
        }
    }
}