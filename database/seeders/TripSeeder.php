<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TripSeeder extends Seeder
{
    public function run(): void
    {
        $buses = DB::table('buses')
            ->where('bus_status', 'Active')
            ->orderBy('id')
            ->limit(3)
            ->get();

        $drivers = DB::table('drivers')
            ->orderBy('id')
            ->limit(2)
            ->get();

        $route = DB::table('routes')
            ->where('route_name', 'Vijayawada to Guntur Express')
            ->where('route_status', 'Active')
            ->first();

        if ($buses->count() < 3 || $drivers->count() < 2 || !$route) {
            throw new \RuntimeException(
                'At least 3 active buses, 2 drivers and the sample route are required.'
            );
        }

        $stopCount = DB::table('route_stops')
            ->where('route_id', $route->id)
            ->count();

        if ($stopCount < 2) {
            throw new \RuntimeException(
                'The sample route must have at least two stops before trips are created.'
            );
        }

        $trips = [
            [
                'bus_id' => $buses[0]->id,
                'driver_id' => $drivers[0]->id,
                'trip_date' => '2027-01-10',
                'departure_time' => '08:00:00',
                'arrival_time' => '09:00:00',
                'trip_status' => 'Scheduled',
            ],
            [
                'bus_id' => $buses[1]->id,
                'driver_id' => $drivers[1]->id,
                'trip_date' => '2027-01-11',
                'departure_time' => '09:00:00',
                'arrival_time' => '10:00:00',
                'trip_status' => 'Scheduled',
            ],
            [
                'bus_id' => $buses[2]->id,
                'driver_id' => $drivers[0]->id,
                'trip_date' => '2027-01-12',
                'departure_time' => '08:30:00',
                'arrival_time' => '09:30:00',
                'trip_status' => 'Scheduled',
            ],
        ];

        foreach ($trips as $data) {
            $bus = $buses->firstWhere('id', $data['bus_id']);

            $tripExists = DB::table('trips')
                ->where('bus_id', $data['bus_id'])
                ->where('driver_id', $data['driver_id'])
                ->where('route_id', $route->id)
                ->where('trip_date', $data['trip_date'])
                ->where('departure_time', $data['departure_time'])
                ->exists();

            if (!$tripExists) {
                DB::table('trips')->insert([
                    ...$data,
                    'route_id' => $route->id,
                    'available_seats' => $bus->seating_capacity,
                    'created_at' => now(),
                ]);
            }
        }
    }
}
