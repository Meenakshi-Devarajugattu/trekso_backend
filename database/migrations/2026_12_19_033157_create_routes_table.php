
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routes', function (Blueprint $table) {
            $table->id();

            $table->string('route_name', 150);
            $table->string('start_location', 150);
            $table->string('end_location', 150);
            $table->decimal('total_distance', 8, 2)->nullable();
            $table->integer('estimated_duration')->nullable();
            $table->string('route_status', 30)->default('Active');

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routes');
    }
};
