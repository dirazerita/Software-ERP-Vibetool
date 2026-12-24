<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MrpSuggestion extends BaseModel
{
    protected $table = 'mrp_suggestions';

    protected $attributes = [
        'status' => 'usulan',
    ];

    protected bool $audit = false;

    protected $casts = [
        'qty' => 'float',
        'need_date' => 'date',
        'order_date' => 'date',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
