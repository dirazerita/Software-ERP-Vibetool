<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionMaterial extends LineModel
{
    protected $table = 'production_materials';

    protected $attributes = [
        'qty_consumed' => 0,
        'cost' => 0,
    ];

    protected $casts = [
        'qty_required' => 'float',
        'qty_consumed' => 'float',
        'cost' => 'float',
    ];

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
