<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends LineModel
{
    protected $table = 'product_units';

    protected $attributes = [
        'factor' => 1,
    ];

    protected $casts = [
        'factor' => 'float',
        'price' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
