<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RfqBid extends BaseModel
{
    protected $table = 'rfq_bids';

    protected $attributes = [
        'status' => 'diundang',
        'total' => 0,
    ];

    protected $casts = [
        'lead_days' => 'integer',
        'submitted_at' => 'datetime',
        'total' => 'float',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RfqBidLine::class, 'rfq_bid_id');
    }
}
