<?php

namespace Database\Seeders;

use App\Models\Route;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StopSeeder extends Seeder
{
    public function run(): void
    {
        $route = Route::where(
            'route_name',
            'Vijayawada to Guntur Express'
        )->firstOrFail();

        $stops = [
            [
                'stop_name' => 'Vijayawada Bus Stand',
                'location' => 'Vijayawada',
                'latitude' => 16.5062,
                'longitude' => 80.6480,
                'stop_order' => 1,
                'arrival_time' => '08:00:00',
            ],
            [
                'stop_name' => 'Benz Circle',
                'location' => 'Vijayawada',
                'latitude' => 16.4972,
                'longitude' => 80.6467,
                'stop_order' => 2,
                'arrival_time' => '08:15:00',
            ],
            [
                'stop_name' => 'Tadepalli',
                'location' => 'Guntur District',
                'latitude' => 16.4833,
                'longitude' => 80.6000,
                'stop_order' => 3,
                'arrival_time' => '08:30:00',
            ],
            [
                'stop_name' => 'Mangalagiri',
                'location' => 'Guntur District',
                'latitude' => 16.4300,
                'longitude' => 80.5500,
                'stop_order' => 4,
                'arrival_time' => '08:45:00',
            ],
            [
                'stop_name' => 'Guntur Bus Stand',
                'location' => 'Guntur',
                'latitude' => 16.3067,
                'longitude' => 80.4365,
                'stop_order' => 5,
                'arrival_time' => '09:00:00',
            ],
        ];

        foreach ($stops as $data) {
            $stop = DB::table('stops')
                ->where('stop_name', $data['stop_name'])
                ->first();

            if (!$stop) {
                $stopId = DB::table('stops')->insertGetId([
                    'stop_name' => $data['stop_name'],
                    'location' => $data['location'],
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                    'created_at' => now(),
                ]);
            } else {
                $stopId = $stop->id;
            }

            $associationExists = DB::table('route_stops')
                ->where('route_id', $route->id)
                ->where('stop_id', $stopId)
                ->exists();

            if (!$associationExists) {
                DB::table('route_stops')->insert([
                    'route_id' => $route->id,
                    'stop_id' => $stopId,
                    'stop_order' => $data['stop_order'],
                    'arrival_time' => $data['arrival_time'],
                    'created_at' => now(),
                ]);
            }
        }
    }
}