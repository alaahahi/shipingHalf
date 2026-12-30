<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('road_batches', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('fingerprint', 64)->unique();
            $table->json('groups');
            $table->timestamps();
        });
        Schema::table('road_shipments', function (Blueprint $table) {
            $table->foreignId('road_batch_id')->nullable()->constrained('road_batches');
            $table->unsignedInteger('batch_position')->nullable();
            $table->string('batch_crossing')->nullable();
            $table->unique(['road_batch_id','batch_position']);
        });
    }

    public function down(): void
    {
        Schema::table('road_shipments', function (Blueprint $table) {
            $table->dropUnique(['road_batch_id','batch_position']);
            $table->dropConstrainedForeignId('road_batch_id');
            $table->dropColumn(['batch_position','batch_crossing']);
        });
        Schema::dropIfExists('road_batches');
    }
};
