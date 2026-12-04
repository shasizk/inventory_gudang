<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RfidCardTemplate extends Model
{
    protected $fillable = ['name', 'image_path', 'layout'];

    protected function casts(): array
    {
        return ['layout' => 'array'];
    }
}
