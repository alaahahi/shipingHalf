<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->date('delivery_approved_at')->nullable()->after('unloaded_at');
            $table->text('delivery_approval_note')->nullable()->after('delivery_approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['delivery_approved_at', 'delivery_approval_note']);
        });
    }
};
