<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('vehicle_locations')->insertOrIgnore([
            'name_ar' => 'في النقل الداخلي',
            'name_en' => 'In Internal Transit',
            'name_ckb' => 'لە گواستنەوەی ناوخۆیی',
            'color' => '#0f766e',
            'sort_order' => 7,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('vehicle_locations')->where('name_en', 'In Internal Transit')->delete();
    }
};
