<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceListItem extends LineModel
{
    protected $table = 'price_list_items';

    protected $attributes = [
        'min_qty' => 1,
        'discount' => 0,
    ];

    protected $casts = [
        'min_qty' => 'float',
        'price' => 'float',
        'discount' => 'float',
    ];

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class, 'price_list_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
