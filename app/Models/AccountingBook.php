<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingBook extends BaseModel
{
    protected $table = 'accounting_books';

    protected $attributes = [
        'use_leases' => false,
        'is_active' => true,
    ];

    protected $casts = [
        'asset_rules' => 'array',
        'ecl' => 'array',
        'use_leases' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(BookEntry::class, 'accounting_book_id');
    }
}
