<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsignmentLine extends LineModel
{
    protected $table = 'consignment_lines';

    protected $attributes = [
        'qty' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'price' => 'float',
    ];

    public function consignment(): BelongsTo
    {
        return $this->belongsTo(Consignment::class, 'consignment_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
