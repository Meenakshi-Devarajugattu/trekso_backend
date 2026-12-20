<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $employeeRole = Role::where('name', 'Employee')->firstOrFail();
        $driverRole = Role::where('name', 'Driver')->firstOrFail();
        $adminRole = Role::where('name', 'Transport Admin')->firstOrFail();

        $users = [
            [
                'name' => 'Admin User',
                'email' => 'admin.test@example.com',
                'role' => $adminRole,
            ],
            [
                'name' => 'Ravi Kumar',
                'email' => 'ravi.test@example.com',
                'role' => $employeeRole,
            ],
            [
                'name' => 'Meena Sharma',
                'email' => 'meena.test@example.com',
                'role' => $driverRole,
            ],
            [
                'name' => 'Kiran Reddy',
                'email' => 'kiran.reddy.test@example.com',
                'role' => $driverRole,
            ],
        ];

        foreach ($users as $userData) {
            $user = User::firstOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'password' => Hash::make('Password@123'),
                    'status' => 'Active',
                ]
            );

            $roleExists = DB::table('user_roles')
                ->where('user_id', $user->id)
                ->where('role_id', $userData['role']->id)
                ->exists();

            if (!$roleExists) {
                DB::table('user_roles')->insert([
                    'user_id' => $user->id,
                    'role_id' => $userData['role']->id,
                    'created_at' => now(),
                ]);
            }
        }
    }
}