<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenueContract extends BaseModel
{
    protected $table = 'revenue_contracts';

    protected $attributes = [
        'variable_price' => 0,
        'billed' => 0,
        'recognized' => 0,
        'asset' => 0,
        'liability' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'price' => 'float',
        'variable_price' => 'float',
        'billed' => 'float',
        'recognized' => 'float',
        'asset' => 'float',
        'liability' => 'float',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function obligations(): HasMany
    {
        return $this->hasMany(RevenueObligation::class, 'revenue_contract_id');
    }
}
