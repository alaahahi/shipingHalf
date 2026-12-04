<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['vehicle_attachments', 'container_attachments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('external')->default(false);
                $table->string('external_file_id')->nullable();
                $table->text('external_url')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['vehicle_attachments', 'container_attachments'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['external', 'external_file_id', 'external_url']);
            });
        }
    }
};
