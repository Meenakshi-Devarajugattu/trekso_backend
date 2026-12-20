<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DriverSeeder extends Seeder
{
    public function run(): void
    {
        $driverRole = Role::where('name', 'Driver')->firstOrFail();

        $drivers = [
            [
                'name' => 'Kiran Reddy',
                'email' => 'kiran.reddy.test@example.com',
                'driver_code' => 'DRV003',
                'license_number' => 'TEST-DL-0003',
                'license_expiry' => '2029-12-31',
                'experience_years' => 3,
                'availability_status' => 'Available',
            ],
        ];

        foreach ($drivers as $data) {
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
                ->where('role_id', $driverRole->id)
                ->exists();

            if (!$roleExists) {
                DB::table('user_roles')->insert([
                    'user_id' => $user->id,
                    'role_id' => $driverRole->id,
                    'created_at' => now(),
                ]);
            }

            Driver::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'driver_code' => $data['driver_code'],
                    'license_number' => $data['license_number'],
                    'license_expiry' => $data['license_expiry'],
                    'experience_years' => $data['experience_years'],
                    'availability_status' => $data['availability_status'],
                ]
            );
        }
    }
}