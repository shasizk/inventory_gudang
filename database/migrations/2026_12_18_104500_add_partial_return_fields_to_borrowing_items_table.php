<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->dateTime('returned_at')->nullable();
            $table->string('returned_by', 80)->nullable();
            $table->string('returned_role', 20)->nullable();
        });

        DB::table('borrowing_items')
            ->whereNull('returned_at')
            ->whereIn('borrowing_id', DB::table('borrowings')->select('id')->whereNotNull('returned_at'))
            ->update([
                'returned_at' => DB::raw(
                    '(SELECT returned_at FROM borrowings WHERE borrowings.id = borrowing_items.borrowing_id)'
                ),
            ]);
    }

    public function down(): void
    {
        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->dropColumn(['returned_at', 'returned_by', 'returned_role']);
        });
    }
};
