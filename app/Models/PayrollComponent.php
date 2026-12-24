<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollComponent extends BaseModel
{
    protected $table = 'payroll_components';

    protected $casts = [
        'amount' => 'float',
        'percent' => 'float',
        'taxable' => 'boolean',
        'for_all' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }
}
