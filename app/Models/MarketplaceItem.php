<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceItem extends BaseModel
{
    protected $table = 'marketplace_items';

    protected bool $audit = false;

    protected $casts = ['sent_at' => 'datetime'];

    public function shop(): BelongsTo
    {
        return $this->belongsTo(MarketplaceShop::class, 'marketplace_shop_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
