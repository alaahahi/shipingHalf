<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trader_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template_type', 40);
            $table->string('locale', 8);
            $table->string('phone', 30)->nullable();
            $table->longText('message');
            $table->string('status', 30)->default('sent');
            $table->string('provider_reference')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->longText('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_message_logs');
    }
};
