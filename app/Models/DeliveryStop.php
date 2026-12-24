<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryStop extends LineModel
{
    protected $table = 'delivery_stops';

    protected $attributes = [
        'position' => 0,
        'weight' => 0,
        'distance' => 0,
        'status' => 'menunggu',
    ];

    protected $casts = [
        'position' => 'integer',
        'lat' => 'float',
        'lng' => 'float',
        'weight' => 'float',
        'distance' => 'float',
        'done_at' => 'datetime',
    ];

    public function deliveryRoute(): BelongsTo
    {
        return $this->belongsTo(DeliveryRoute::class, 'delivery_route_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
