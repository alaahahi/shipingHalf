<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('name_ckb');
            $table->string('color', 20)->default('#4f46e5');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreignId('vehicle_location_id')->nullable()->after('status')->constrained('vehicle_locations')->nullOnDelete();
        });

        Schema::create('vehicle_location_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_location_id')->nullable()->constrained('vehicle_locations')->nullOnDelete();
            $table->foreignId('to_location_id')->constrained('vehicle_locations')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();
            $table->index(['vehicle_id', 'changed_at']);
        });

        $now = now();
        $locations = [
            ['name_ar' => 'تم الشراء', 'name_en' => 'Purchased', 'name_ckb' => 'کڕدراوە', 'color' => '#2563eb'],
            ['name_ar' => 'في الميناء', 'name_en' => 'At Port', 'name_ckb' => 'لە بەندەر', 'color' => '#eab308'],
            ['name_ar' => 'في النقل الداخلي', 'name_en' => 'In Internal Transit', 'name_ckb' => 'لە گواستنەوەی ناوخۆیی', 'color' => '#0f766e'],
            ['name_ar' => 'داخل الحاوية', 'name_en' => 'In Container', 'name_ckb' => 'لە ناو کۆنتێنەر', 'color' => '#7c3aed'],
            ['name_ar' => 'وصلت المعبر', 'name_en' => 'At Border', 'name_ckb' => 'گەیشتە سنوور', 'color' => '#f97316'],
            ['name_ar' => 'وصلت أربيل', 'name_en' => 'Arrived Erbil', 'name_ckb' => 'گەیشتە هەولێر', 'color' => '#16a34a'],
            ['name_ar' => 'تم التسليم', 'name_en' => 'Delivered', 'name_ckb' => 'ڕادەستی کرا', 'color' => '#64748b'],
        ];
        foreach ($locations as $order => $location) {
            DB::table('vehicle_locations')->insert([...$location, 'sort_order' => $order + 1, 'enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        $purchasedId = DB::table('vehicle_locations')->where('name_en', 'Purchased')->value('id');
        DB::table('vehicles')->whereNull('vehicle_location_id')->update(['vehicle_location_id' => $purchasedId]);
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_location_histories');
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropConstrainedForeignId('vehicle_location_id'));
        Schema::dropIfExists('vehicle_locations');
    }
};
