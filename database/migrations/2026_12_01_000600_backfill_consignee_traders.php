<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('vehicles')->whereNull('consignee_trader_id')->whereNotNull('consignee_name')->orderBy('id')->chunkById(200, function ($vehicles) {
            foreach ($vehicles as $vehicle) {
                $name = trim($vehicle->consignee_name);
                if ($name === '') continue;

                $phone = null;
                if (preg_match('/(?:\\+?\\d[\\d\\s().-]{6,}\\d)/u', $name, $match)) {
                    $phone = preg_replace('/[^0-9+]/', '', $match[0]);
                    $name = trim(preg_replace('/'.preg_quote($match[0], '/').'/u', '', $name), " \\t\\n\\r\\0\\x0B-–—|,;()");
                }
                if ($name === '') continue;

                $trader = DB::table('traders')->where('name', $name)->first();
                if ($trader) {
                    if ($phone && ! $trader->phone) DB::table('traders')->where('id', $trader->id)->update(['phone' => $phone, 'updated_at' => now()]);
                    $traderId = $trader->id;
                } else {
                    $traderId = DB::table('traders')->insertGetId(['name' => $name, 'phone' => $phone, 'opening_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }

                DB::table('vehicles')->where('id', $vehicle->id)->update(['consignee_trader_id' => $traderId, 'consignee_name' => $name]);
            }
        });
    }

    public function down(): void
    {
        // Keep generated trader accounts and links so rolling back never removes user data.
    }
};
