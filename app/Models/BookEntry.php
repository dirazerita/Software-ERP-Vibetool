<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookEntry extends BaseModel
{
    protected $table = 'book_entries';

    protected $attributes = [
        'kind' => 'manual',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function accountingBook(): BelongsTo
    {
        return $this->belongsTo(AccountingBook::class, 'accounting_book_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BookEntryLine::class, 'book_entry_id');
    }
}
