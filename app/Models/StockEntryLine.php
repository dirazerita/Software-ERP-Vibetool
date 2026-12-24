<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockEntryLine extends LineModel
{
    protected $table = 'stock_entry_lines';

    protected $attributes = [
        'system_qty' => 0,
        'qty' => 0,
    ];

    protected $casts = [
        'expired_at' => 'date',
        'system_qty' => 'float',
        'qty' => 'float',
        'unit_cost' => 'float',
    ];

    public function stockEntry(): BelongsTo
    {
        return $this->belongsTo(StockEntry::class, 'stock_entry_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'to_location_id');
    }
}
