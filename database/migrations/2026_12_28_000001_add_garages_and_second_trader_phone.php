<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreignId('garage_id')->nullable()->after('vehicle_location_id')->constrained('garages')->nullOnDelete();
        });

        Schema::table('vehicle_locations', function (Blueprint $table) {
            $table->boolean('has_garage')->default(false);
        });

        // Garages are used for cars that reached Erbil, whichever way the name is spelled.
        DB::table('vehicle_locations')->where('name_ar', 'like', '%ربيل%')->update(['has_garage' => true]);

        Schema::table('traders', function (Blueprint $table) {
            $table->string('phone2', 30)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('traders', fn (Blueprint $table) => $table->dropColumn('phone2'));
        Schema::table('vehicle_locations', fn (Blueprint $table) => $table->dropColumn('has_garage'));
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropConstrainedForeignId('garage_id'));
        Schema::dropIfExists('garages');
    }
};
