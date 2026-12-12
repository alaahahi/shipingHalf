<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_locations', function (Blueprint $table) {
            $table->boolean('is_delivery_default')->default(false)->after('enabled');
        });

        // Mark "تم التسليم / Delivered" as the default delivery location
        DB::table('vehicle_locations')->where('name_en', 'Delivered')->update(['is_delivery_default' => true]);
    }

    public function down(): void
    {
        Schema::table('vehicle_locations', function (Blueprint $table) {
            $table->dropColumn('is_delivery_default');
        });
    }
};
