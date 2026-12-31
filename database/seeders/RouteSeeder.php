<?php

namespace Database\Seeders;

use App\Models\Route;
use Illuminate\Database\Seeder;

class RouteSeeder extends Seeder
{
    public function run(): void
    {
        $routes = [
            [
                'route_name' => 'Vijayawada to Guntur Express',
                'route_code' => 'RTE-VJA-GNT',
                'description' => 'Daily express service between Vijayawada and Guntur.',
                'start_location' => 'Vijayawada',
                'end_location' => 'Guntur',
                'total_distance' => 35.00,
                'estimated_duration' => 60,
                'route_status' => 'Active',
            ],
        ];

        foreach ($routes as $data) {
            Route::updateOrCreate(
                ['route_name' => $data['route_name']],
                $data
            );
        }
    }
}
