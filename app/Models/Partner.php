<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Partner extends BaseModel
{
    protected $table = 'partners';

    protected $casts = [
        'is_customer' => 'boolean',
        'is_vendor' => 'boolean',
        'term_days' => 'integer',
        'credit_limit' => 'float',
        'points' => 'integer',
        'is_blocked' => 'boolean',
        'custom' => 'array',
    ];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'salesperson_id');
    }
}
