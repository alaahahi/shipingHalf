<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spreadsheet_import_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->string('file_key', 64);
            $table->string('file_name');
            $table->json('headers');
            $table->json('rows');
            $table->timestamps();
            $table->unique(['type', 'file_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spreadsheet_import_snapshots');
    }
};
