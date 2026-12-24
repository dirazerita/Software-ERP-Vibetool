<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PickingLine extends LineModel
{
    protected $table = 'picking_lines';

    protected $attributes = [
        'done_qty' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'done_qty' => 'float',
    ];

    public function picking(): BelongsTo
    {
        return $this->belongsTo(Picking::class, 'picking_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
}
