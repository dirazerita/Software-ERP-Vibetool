<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Promotion extends BaseModel
{
    protected $table = 'promotions';

    protected $attributes = [
        'min_qty' => 0,
        'min_amount' => 0,
        'value' => 0,
        'free_qty' => 0,
        'channel' => 'semua',
        'is_active' => true,
        'used_count' => 0,
    ];

    protected $casts = [
        'min_qty' => 'float',
        'min_amount' => 'float',
        'value' => 'float',
        'free_qty' => 'float',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'is_active' => 'boolean',
        'used_count' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function freeProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'free_product_id');
    }
}
