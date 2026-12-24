<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lease extends BaseModel
{
    protected $table = 'leases';

    protected $attributes = [
        'rate' => 10,
        'initial_cost' => 0,
        'status' => 'aktif',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'months' => 'integer',
        'payment' => 'float',
        'rate' => 'float',
        'initial_cost' => 'float',
        'ended_at' => 'date',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }
}
