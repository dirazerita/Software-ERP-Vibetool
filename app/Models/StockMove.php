<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMove extends BaseModel
{
    protected $table = 'stock_moves';

    protected $attributes = [
        'unit_cost' => 0,
        'value' => 0,
        'remaining_qty' => 0,
        'remaining_value' => 0,
    ];

    protected bool $audit = false;

    protected $casts = [
        'date' => 'date',
        'qty' => 'float',
        'unit_cost' => 'float',
        'value' => 'float',
        'remaining_qty' => 'float',
        'remaining_value' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
