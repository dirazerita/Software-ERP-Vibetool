<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class QualityCheck extends BaseModel
{
    protected $table = 'quality_checks';

    protected $attributes = [
        'stage' => 'masuk',
        'qty' => 0,
        'qty_pass' => 0,
        'qty_fail' => 0,
        'status' => 'menunggu',
    ];

    protected $casts = [
        'qty' => 'float',
        'qty_pass' => 'float',
        'qty_fail' => 'float',
        'results' => 'array',
        'checked_at' => 'datetime',
    ];

    public function qualityPlan(): BelongsTo
    {
        return $this->belongsTo(QualityPlan::class, 'quality_plan_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
