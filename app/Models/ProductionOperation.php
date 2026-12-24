<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionOperation extends LineModel
{
    protected $table = 'production_operations';

    protected $casts = [
        'sequence' => 'integer',
        'planned_minutes' => 'float',
        'actual_minutes' => 'float',
        'scheduled_date' => 'date',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'qty_good' => 'float',
        'qty_reject' => 'float',
        'downtime_minutes' => 'float',
    ];

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
