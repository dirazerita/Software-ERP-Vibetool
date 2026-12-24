<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalLine extends LineModel
{
    protected $table = 'rental_lines';

    protected $attributes = [
        'qty' => 1,
        'rate' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'rate' => 'float',
    ];

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'rental_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
