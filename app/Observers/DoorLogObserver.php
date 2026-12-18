<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\DoorLog;

class DoorLogObserver
{
    public function created(DoorLog $doorLog): void
    {
        $this->record($doorLog);
    }

    public function updated(DoorLog $doorLog): void
    {
        $this->record($doorLog);
    }

    private function record(DoorLog $doorLog): void
    {
        if ($doorLog->door !== 'gudang') {
            return;
        }

        AuditLog::updateOrCreate(
            ['door_log_id' => $doorLog->id],
            [
                'user_id' => null,
                'user_name' => $doorLog->name,
                'role' => $doorLog->role,
                'module' => 'Smart Lock',
                'action' => $doorLog->method === 'alarm' ? 'forced_open' : 'door',
                'description' => trim(implode(' — ', array_filter([
                    $doorLog->reason,
                    $doorLog->uid ? 'UID ' . $doorLog->uid : null,
                ]))),
                'ip' => request()->ip(),
                'at' => $doorLog->at ?? now(),
            ]
        );
    }
}
