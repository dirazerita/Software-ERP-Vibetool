<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollComponent extends BaseModel
{
    protected $table = 'payroll_components';

    protected $attributes = [
        'kind' => 'tunjangan',
        'amount' => 0,
        'percent' => 0,
        'taxable' => true,
        'for_all' => true,
        'is_active' => true,
    ];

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
