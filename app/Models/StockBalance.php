<?php

namespace App\Models;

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
}
