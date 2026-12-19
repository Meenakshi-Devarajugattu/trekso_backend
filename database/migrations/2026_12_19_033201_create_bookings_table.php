
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();

            $table->foreignId('employee_id')
                ->constrained('employees');

            $table->foreignId('trip_id')
                ->constrained('trips');

            $table->foreignId('pickup_stop_id')
                ->constrained('stops');

            $table->foreignId('dropoff_stop_id')
                ->constrained('stops');

            $table->string('seat_number', 20);

            $table->timestamp('booking_date')->useCurrent();

            $table->string('booking_status', 30)
                ->default('Confirmed');

            $table->string('cancellation_reason', 255)->nullable();

            $table->unique(
                ['trip_id', 'seat_number'],
                'unique_trip_seat'
            );

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
