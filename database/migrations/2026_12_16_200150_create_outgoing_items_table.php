<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outgoing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serial_number_id')
                ->unique()
                ->constrained('serial_numbers')
                ->restrictOnDelete();
            $table->string('source', 10);
            $table->string('created_by', 80);
            $table->string('role', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outgoing_items');
    }
};