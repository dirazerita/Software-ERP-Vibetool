<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskItem extends BaseModel
{
    protected $table = 'risk_items';

    protected $attributes = [
        'likelihood' => 3,
        'severity' => 3,
        'score' => 9,
        'likelihood_after' => 2,
        'severity_after' => 2,
        'score_after' => 4,
    ];

    protected $casts = [
        'likelihood' => 'integer',
        'severity' => 'integer',
        'score' => 'integer',
        'likelihood_after' => 'integer',
        'severity_after' => 'integer',
        'score_after' => 'integer',
        'review_at' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
