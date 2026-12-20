<?php

namespace Database\Seeders;

use App\Models\Bus;
use Illuminate\Database\Seeder;

class BusSeeder extends Seeder
{
    public function run(): void
    {
        $buses = [
            [
                'bus_number' => 'BUS003',
                'registration_number' => 'TEST-AP-01-0003',
                'bus_model' => 'Ashok Leyland Viking',
                'seating_capacity' => 50,
                'bus_status' => 'Active',
            ],
        ];

        foreach ($buses as $data) {
            Bus::firstOrCreate(
                ['bus_number' => $data['bus_number']],
                $data
            );
        }
    }
}