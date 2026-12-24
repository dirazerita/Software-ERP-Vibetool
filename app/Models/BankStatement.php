<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatement extends BaseModel
{
    protected $table = 'bank_statements';

    protected $attributes = [
        'status' => 'belum',
    ];

    protected bool $audit = false;

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
        'balance' => 'float',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'journal_line_id');
    }
}
