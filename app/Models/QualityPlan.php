<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QualityPlan extends BaseModel
{
    protected $table = 'quality_plans';

    protected $attributes = [
        'stage' => 'masuk',
        'is_active' => true,
    ];

    protected $casts = [
        'parameters' => 'array',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
