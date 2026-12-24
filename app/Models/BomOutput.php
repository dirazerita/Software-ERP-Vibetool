<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomOutput extends LineModel
{
    protected $table = 'bom_outputs';

    protected $attributes = [
        'cost_share' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'cost_share' => 'float',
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
