<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomLine extends LineModel
{
    protected $table = 'bom_lines';

    protected $attributes = [
        'scrap_pct' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'scrap_pct' => 'float',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
