
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boarding_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('booking_id')
                ->unique()
                ->constrained('bookings');

            $table->timestamp('boarding_time')->nullable();

            $table->string('boarding_status', 30)
                ->default('Not Boarded');

            $table->foreignId('verified_by')
                ->nullable()
                ->constrained('drivers');

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boarding_records');
    }
};
