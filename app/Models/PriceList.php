<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceList extends BaseModel
{
    protected $table = 'price_lists';

    protected $attributes = [
        'currency' => 'IDR',
        'percent' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'percent' => 'float',
        'starts_at' => 'date',
        'ends_at' => 'date',
        'is_active' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class, 'price_list_id');
    }
}
