<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shipment extends BaseModel
{
    protected $table = 'shipments';

    protected $attributes = [
        'provider' => 'manual',
        'weight' => 1,
        'cost' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'weight' => 'float',
        'length' => 'float',
        'width' => 'float',
        'height' => 'float',
        'cost' => 'float',
        'history' => 'array',
        'checked_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
