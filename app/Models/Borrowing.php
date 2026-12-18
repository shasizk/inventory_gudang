<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Borrowing extends Model
{
    protected $fillable = [
        'member_number',
        'borrower_name',
        'borrower_role',
        'due_at',
        'note',
        'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BorrowingItem::class);
    }
}