<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Amortization extends BaseModel
{
    protected $table = 'amortizations';

    protected $attributes = [
        'posted_months' => 0,
        'status' => 'aktif',
    ];

    protected $casts = [
        'total' => 'float',
        'months' => 'integer',
        'start_date' => 'date',
        'posted_months' => 'integer',
    ];

    public function balanceAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'balance_account_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}
