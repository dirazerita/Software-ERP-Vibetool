<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeLoan extends BaseModel
{
    protected $table = 'employee_loans';

    protected $attributes = [
        'paid' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
        'installment' => 'float',
        'paid' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }
}
