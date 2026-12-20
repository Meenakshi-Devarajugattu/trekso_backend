<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::firstOrCreate(
            ['name' => 'Employee'],
            ['description' => 'Employee who books bus seats and views trips']
        );

        Role::firstOrCreate(
            ['name' => 'Driver'],
            ['description' => 'Driver who manages assigned bus trips and boarding']
        );

        Role::firstOrCreate(
            ['name' => 'Transport Admin'],
            ['description' => 'Administrator who manages transport operations']
        );
    }
}