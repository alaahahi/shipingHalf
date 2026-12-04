<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transport_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('payer_name', 150);
            $table->decimal('amount', 18, 2);
            $table->char('currency', 3)->default('USD');
            $table->date('paid_at');
            $table->timestamps();
            $table->index(['vehicle_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_receipts');
    }
};
