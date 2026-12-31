<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->string('route_code', 50)->nullable()->after('route_name');
            $table->text('description')->nullable()->after('end_location');
        });

        $routes = DB::table('routes')
            ->whereNull('route_code')
            ->orderBy('id')
            ->get(['id']);

        foreach ($routes as $route) {
            DB::table('routes')
                ->where('id', $route->id)
                ->update([
                    'route_code' => 'RTE-' . str_pad((string) $route->id, 4, '0', STR_PAD_LEFT),
                ]);
        }

        Schema::table('routes', function (Blueprint $table) {
            $table->unique('route_name', 'routes_route_name_unique');
            $table->unique('route_code', 'routes_route_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->dropUnique('routes_route_name_unique');
            $table->dropUnique('routes_route_code_unique');
            $table->dropColumn(['route_code', 'description']);
        });
    }
};
