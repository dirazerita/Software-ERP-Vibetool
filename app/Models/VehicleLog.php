<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleLog extends BaseModel
{
    protected $table = 'vehicle_logs';

    protected $attributes = [
        'kind' => 'bbm',
        'cost' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'odometer' => 'integer',
        'liters' => 'float',
        'cost' => 'float',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
