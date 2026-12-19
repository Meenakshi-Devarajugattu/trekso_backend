
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->id();

            $table->foreignId('bus_id')
                ->constrained('buses');

            $table->foreignId('driver_id')
                ->constrained('drivers');

            $table->foreignId('route_id')
                ->constrained('routes');

            $table->date('trip_date');
            $table->time('departure_time');
            $table->time('arrival_time')->nullable();
            $table->integer('available_seats');
            $table->string('trip_status', 30)->default('Scheduled');

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
