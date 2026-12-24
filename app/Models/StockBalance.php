<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends BaseModel
{
    protected $table = 'stock_balances';

    protected $attributes = [
        'location_id' => 0,
        'lot_id' => 0,
        'qty' => 0,
    ];

    protected bool $audit = false;

    protected $casts = [
        'product_id' => 'integer',
        'warehouse_id' => 'integer',
        'location_id' => 'integer',
        'lot_id' => 'integer',
        'qty' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}
