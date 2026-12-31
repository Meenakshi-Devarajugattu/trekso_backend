<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('route_stops', function (Blueprint $table) {
            $table->boolean('pickup_available')->default(true)->after('stop_order');
            $table->boolean('drop_available')->default(true)->after('pickup_available');
        });
    }

    public function down(): void
    {
        Schema::table('route_stops', function (Blueprint $table) {
            $table->dropColumn(['pickup_available', 'drop_available']);
        });
    }
};
