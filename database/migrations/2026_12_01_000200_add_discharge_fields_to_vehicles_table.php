<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('bill_of_lading', 80)->nullable()->index()->after('container_id');
            $table->string('release_status', 20)->nullable()->after('bill_of_lading');
            $table->string('crossing_point', 120)->nullable()->after('border_arrival_date');
            $table->string('destination', 120)->nullable()->after('crossing_point');
            $table->string('consignee_name', 180)->nullable()->after('crossing_point');
            $table->date('unloaded_at')->nullable()->after('consignee_name');
            $table->string('internal_driver_name', 120)->nullable()->after('unloaded_at');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropIndex(['bill_of_lading']);
            $table->dropColumn(['bill_of_lading', 'release_status', 'crossing_point', 'destination', 'consignee_name', 'unloaded_at', 'internal_driver_name']);
        });
    }
};
