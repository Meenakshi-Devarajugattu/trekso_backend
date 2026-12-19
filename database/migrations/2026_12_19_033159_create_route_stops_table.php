
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_stops', function (Blueprint $table) {
            $table->id();

            $table->foreignId('route_id')
                ->constrained('routes')
                ->cascadeOnDelete();

            $table->foreignId('stop_id')
                ->constrained('stops')
                ->cascadeOnDelete();

            $table->integer('stop_order');
            $table->time('arrival_time')->nullable();

            $table->unique(
                ['route_id', 'stop_id'],
                'unique_route_stop'
            );

            $table->unique(
                ['route_id', 'stop_order'],
                'unique_route_stop_order'
            );

            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_stops');
    }
};
