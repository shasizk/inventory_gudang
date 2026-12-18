<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('door_log_id')->nullable()->unique();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name', 100);
            $table->string('role', 50)->nullable();
            $table->string('module', 80)->index();
            $table->string('action', 40)->index();
            $table->text('description');
            $table->string('ip', 45)->nullable();
            $table->dateTime('at')->index();
            $table->timestamps();
        });

        DB::table('door_logs')
            ->where('door', 'gudang')
            ->orderBy('id')
            ->chunk(500, function ($logs): void {
            $rows = $logs->map(fn ($log) => [
                'door_log_id' => $log->id,
                'user_id' => null,
                'user_name' => $log->name,
                'role' => $log->role,
                'module' => 'Smart Lock',
                'action' => $log->method === 'alarm' ? 'forced_open' : 'door',
                'description' => trim(implode(' — ', array_filter([
                    $log->reason,
                    $log->uid ? 'UID ' . $log->uid : null,
                ]))),
                'ip' => null,
                'at' => $log->at,
                'created_at' => $log->created_at,
                'updated_at' => $log->updated_at,
            ])->all();

            if ($rows !== []) {
                DB::table('audit_logs')->insert($rows);
            }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
