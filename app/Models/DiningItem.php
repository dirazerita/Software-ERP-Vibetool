<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiningItem extends LineModel
{
    protected $table = 'dining_items';

    protected $attributes = [
        'qty' => 1,
        'qty_paid' => 0,
        'price' => 0,
        'status' => 'antre',
        'source' => 'kasir',
    ];

    protected $casts = [
        'qty' => 'float',
        'qty_paid' => 'float',
        'price' => 'float',
        'choices' => 'array',
        'sent_at' => 'datetime',
        'started_at' => 'datetime',
        'ready_at' => 'datetime',
        'served_at' => 'datetime',
    ];

    public function diningOrder(): BelongsTo
    {
        return $this->belongsTo(DiningOrder::class, 'dining_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function kitchenStation(): BelongsTo
    {
        return $this->belongsTo(KitchenStation::class, 'kitchen_station_id');
    }
}
