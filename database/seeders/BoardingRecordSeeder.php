<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BoardingRecordSeeder extends Seeder
{
    public function run(): void
    {
        $bookings = DB::table('bookings')
            ->join('trips', 'bookings.trip_id', '=', 'trips.id')
            ->select('bookings.id as booking_id', 'trips.driver_id')
            ->orderBy('bookings.id')
            ->limit(3)
            ->get();

        if ($bookings->count() < 3) {
            throw new \RuntimeException('At least 3 bookings are required.');
        }

        foreach ($bookings as $booking) {
            $exists = DB::table('boarding_records')
                ->where('booking_id', $booking->booking_id)
                ->exists();

            if (!$exists) {
                DB::table('boarding_records')->insert([
                    'booking_id' => $booking->booking_id,
                    'boarding_time' => now(),
                    'boarding_status' => 'Boarded',
                    'verified_by' => $booking->driver_id,
                    'created_at' => now(),
                ]);
            }
        }
    }
}
