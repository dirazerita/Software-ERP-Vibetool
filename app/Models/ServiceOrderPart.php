<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceOrderPart extends LineModel
{
    protected $table = 'service_order_parts';

    protected $attributes = [
        'qty' => 1,
        'price' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'price' => 'float',
    ];

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class, 'service_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
