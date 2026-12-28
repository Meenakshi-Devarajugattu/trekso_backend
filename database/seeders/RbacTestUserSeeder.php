<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class RbacTestUserSeeder extends Seeder
{
    /**
     * Create synthetic development accounts for authentication and RBAC testing.
     */
    public function run(): void
    {
        $accounts = [
            [
                'name' => 'Rahul Kumar',
                'email' => 'rahul@example.com',
                'role' => 'Employee',
            ],
            [
                'name' => 'Arjun Kumar',
                'email' => 'arjun@example.com',
                'role' => 'Driver',
            ],
            [
                'name' => 'Admin User',
                'email' => 'admin@example.com',
                'role' => 'Transport Admin',
            ],
        ];

        foreach ($accounts as $account) {
            $role = Role::where('name', $account['role'])->firstOrFail();

            $user = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make('Trekso@123'),
                ]
            );

            $user->roles()->sync([$role->id]);
        }
    }
}
