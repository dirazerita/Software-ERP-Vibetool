<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookEntryLine extends LineModel
{
    protected $table = 'book_entry_lines';

    protected $attributes = [
        'debit' => 0,
        'credit' => 0,
    ];

    protected $casts = [
        'debit' => 'float',
        'credit' => 'float',
    ];

    public function bookEntry(): BelongsTo
    {
        return $this->belongsTo(BookEntry::class, 'book_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
