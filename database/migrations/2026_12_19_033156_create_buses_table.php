
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buses', function (Blueprint $table) {
            $table->id();

            $table->string('bus_number', 50)->unique();
            $table->string('registration_number', 50)->unique();
            $table->string('bus_model', 100);
            $table->integer('seating_capacity');
            $table->string('bus_status', 30)->default('Active');

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buses');
    }
};
