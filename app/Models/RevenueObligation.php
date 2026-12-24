<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenueObligation extends LineModel
{
    protected $table = 'revenue_obligations';

    protected $attributes = [
        'standalone_price' => 0,
        'allocated' => 0,
        'method' => 'sekaligus',
        'progress' => 0,
        'recognized' => 0,
    ];

    protected $casts = [
        'standalone_price' => 'float',
        'allocated' => 'float',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'progress' => 'float',
        'recognized' => 'float',
        'satisfied_at' => 'date',
    ];

    public function revenueContract(): BelongsTo
    {
        return $this->belongsTo(RevenueContract::class, 'revenue_contract_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function recognitions(): HasMany
    {
        return $this->hasMany(RevenueRecognition::class, 'revenue_obligation_id');
    }
}
