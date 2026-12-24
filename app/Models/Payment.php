<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends BaseModel
{
    protected $table = 'payments';

    protected $attributes = [
        'method' => 'transfer',
        'currency' => 'IDR',
        'rate' => 1,
        'amount' => 0,
        'withholding' => 0,
        'charge' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'rate' => 'float',
        'amount' => 'float',
        'withholding' => 'float',
        'charge' => 'float',
        'giro_due' => 'date',
        'custom' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function withholdingAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'withholding_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'payment_id');
    }
}
