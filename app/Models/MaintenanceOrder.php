<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceOrder extends BaseModel
{
    protected $table = 'maintenance_orders';

    protected $attributes = [
        'kind' => 'preventif',
        'status' => 'dijadwalkan',
        'cost' => 0,
        'downtime_minutes' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'cost' => 'float',
        'downtime_minutes' => 'integer',
        'finished_at' => 'datetime',
    ];

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
