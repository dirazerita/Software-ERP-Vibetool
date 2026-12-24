<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTarget extends BaseModel
{
    protected $table = 'sales_targets';

    protected $attributes = [
        'commission_pct' => 0,
        'bonus' => 0,
    ];

    protected $casts = [
        'target' => 'float',
        'commission_pct' => 'float',
        'bonus' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
