<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $fillable = [
        'door_log_id',
        'user_id',
        'user_name',
        'role',
        'module',
        'action',
        'description',
        'ip',
        'at',
    ];

    protected function casts(): array
    {
        return [
            'at' => 'datetime',
        ];
    }
}
