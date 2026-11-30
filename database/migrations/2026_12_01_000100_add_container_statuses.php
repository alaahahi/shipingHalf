<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('container_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 100);
            $table->string('name_en', 100);
            $table->string('name_ckb', 100);
            $table->string('color', 7)->default('#4f46e5');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        $now = now();
        $statuses = [
            ['name_ar' => 'ترقب الفتح', 'name_en' => 'Awaiting opening', 'name_ckb' => 'چاوەڕوانی کردنەوە', 'color' => '#f59e0b'],
            ['name_ar' => 'في الميناء', 'name_en' => 'At port', 'name_ckb' => 'لە بەندەر', 'color' => '#3b82f6'],
            ['name_ar' => 'تم الفتح', 'name_en' => 'Opened', 'name_ckb' => 'کرایەوە', 'color' => '#22c55e'],
        ];
        foreach ($statuses as $index => $status) {
            DB::table('container_statuses')->insert($status + [
                'sort_order' => $index + 1,
                'enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('containers', function (Blueprint $table) {
            $table->foreignId('container_status_id')->nullable()->after('status')->constrained('container_statuses')->nullOnDelete();
        });

        $defaultStatusId = DB::table('container_statuses')->orderBy('sort_order')->value('id');
        DB::table('containers')->whereNull('container_status_id')->update(['container_status_id' => $defaultStatusId]);

        $sequence = (int) DB::table('containers')->max('sequence_no');
        DB::table('containers')->whereNull('sequence_no')->orderBy('id')->get(['id'])->each(function ($container) use (&$sequence) {
            DB::table('containers')->where('id', $container->id)->update(['sequence_no' => ++$sequence]);
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('container_status_id');
        });
        Schema::dropIfExists('container_statuses');
    }
};
