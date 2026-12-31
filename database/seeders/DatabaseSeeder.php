<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            RbacTestUserSeeder::class,
            UserSeeder::class,
            EmployeeSeeder::class,
            DriverSeeder::class,
            BusSeeder::class,
            RouteSeeder::class,
            StopSeeder::class,
            TripSeeder::class,
            BookingSeeder::class,
            BoardingRecordSeeder::class,
        ]);
    }
}