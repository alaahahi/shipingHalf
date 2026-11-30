<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('traders', function (Blueprint $table) {
            $table->string('type', 20)->default('trader')->after('name')->index();
        });

        DB::table('traders')->whereIn('id', DB::table('vehicles')->whereNotNull('consignee_trader_id')->select('consignee_trader_id'))->update(['type' => 'company']);
    }

    public function down(): void
    {
        Schema::table('traders', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
};
