<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTarget extends BaseModel
{
    protected $table = 'sales_targets';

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
