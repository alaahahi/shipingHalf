<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('stock_no')->nullable()->change();
        });

        DB::table('vehicles')->where('stock_no', 'like', 'VIN-%')->orderBy('id')->chunkById(200, function ($vehicles) {
            foreach ($vehicles as $vehicle) {
                if ($vehicle->stock_no === 'VIN-'.$vehicle->vin) {
                    DB::table('vehicles')->where('id', $vehicle->id)->update(['stock_no' => null]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('vehicles')
            ->whereNull('stock_no')
            ->update(['stock_no' => DB::raw("CONCAT('VIN-', vin)")]);

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('stock_no')->nullable(false)->change();
        });
    }
};
