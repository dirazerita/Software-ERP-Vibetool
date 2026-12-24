<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tax extends BaseModel
{
    protected $table = 'taxes';

    protected $casts = [
        'rate' => 'float',
        'dpp_factor' => 'float',
        'is_active' => 'boolean',
    ];

    public function salesAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'sales_account_id');
    }

    public function purchaseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'purchase_account_id');
    }
}
