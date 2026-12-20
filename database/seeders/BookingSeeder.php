<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BookingSeeder extends Seeder
{
    public function run(): void
    {
        $route = DB::table('routes')
            ->where('route_name', 'Vijayawada to Guntur Express')
            ->first();

        if (!$route) {
            throw new \RuntimeException('Sample route not found.');
        }

        $trips = DB::table('trips')
            ->where('route_id', $route->id)
            ->orderBy('id')
            ->limit(3)
            ->get();

        $employees = DB::table('employees')
            ->orderBy('id')
            ->limit(3)
            ->get();

        if ($trips->count() < 3 || $employees->count() < 3) {
            throw new \RuntimeException(
                'At least 3 trips on the sample route and 3 employees are required.'
            );
        }

        $stops = DB::table('route_stops')
            ->where('route_id', $route->id)
            ->orderBy('stop_order')
            ->get();

        if ($stops->count() < 2) {
            throw new \RuntimeException('At least two route stops are required.');
        }

        foreach ($trips as $index => $trip) {
            $seatNumber = 'A' . ($index + 1);

            $bookingExists = DB::table('bookings')
                ->where('trip_id', $trip->id)
                ->where('seat_number', $seatNumber)
                ->exists();

            if (!$bookingExists) {
                DB::table('bookings')->insert([
                    'employee_id' => $employees[$index]->id,
                    'trip_id' => $trip->id,
                    'pickup_stop_id' => $stops->first()->stop_id,
                    'dropoff_stop_id' => $stops->last()->stop_id,
                    'seat_number' => $seatNumber,
                    'booking_date' => now(),
                    'booking_status' => 'Confirmed',
                    'cancellation_reason' => null,
                    'created_at' => now(),
                ]);
            }
        }
    }
}
