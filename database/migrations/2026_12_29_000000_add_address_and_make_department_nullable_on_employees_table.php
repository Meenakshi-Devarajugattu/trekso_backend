<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('address', 255)->nullable()->after('office_location');
            $table->string('department', 100)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('employees')
            ->whereNull('department')
            ->update(['department' => 'Unassigned']);

        Schema::table('employees', function (Blueprint $table) {
            $table->string('department', 100)->nullable(false)->change();
            $table->dropColumn('address');
        });
    }
};
