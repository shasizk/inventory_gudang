<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockSetting extends Model
{
    protected $fillable = [
        'category_id',
        'item_name',
        'min_stock',
        'unit',
    ];
}