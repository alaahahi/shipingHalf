<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->date('entry_date')->nullable()->after('purchased_at');
            $table->date('container_opened_date')->nullable()->after('entry_date');
            $table->date('border_arrival_date')->nullable()->after('container_opened_date');
            $table->date('arrival_date')->nullable()->after('border_arrival_date');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['entry_date', 'container_opened_date', 'border_arrival_date', 'arrival_date']);
        });
    }
};
