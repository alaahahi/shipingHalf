<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->date('sold_at')->nullable()->after('sale_price');
            $table->string('buyer_name', 180)->nullable()->after('sold_at');
            $table->string('buyer_phone', 50)->nullable()->after('buyer_name');
            $table->text('sale_notes')->nullable()->after('buyer_phone');
            $table->index(['status', 'sold_at']);
        });

        Schema::create('vehicle_sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('paid_at');
            $table->string('note', 1000)->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_sale_payments');
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropIndex(['status', 'sold_at']);
            $table->dropColumn(['sold_at', 'buyer_name', 'buyer_phone', 'sale_notes']);
        });
    }
};
