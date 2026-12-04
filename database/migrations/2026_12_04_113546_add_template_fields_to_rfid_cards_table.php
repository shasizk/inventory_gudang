<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rfid_cards', function (Blueprint $table) {
            $table->foreignId('template_id')
                ->nullable()
                ->constrained('rfid_card_templates')
                ->nullOnDelete();

            $table->string('photo_path')->nullable();
            $table->json('photo_crop')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rfid_cards', function (Blueprint $table) {
            //
        });
    }
};
