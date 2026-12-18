<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('item_name', 120);
            $table->unsignedInteger('min_stock')->default(0);
            $table->string('unit', 20)->default('unit');
            $table->timestamps();

            $table->unique(['category_id', 'item_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_settings');
    }
};