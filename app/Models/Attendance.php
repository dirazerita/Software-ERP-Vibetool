<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends BaseModel
{
    protected $table = 'attendances';

    protected $attributes = [
        'status' => 'hadir',
        'late_minutes' => 0,
        'worked_minutes' => 0,
        'source' => 'web',
    ];

    protected bool $audit = false;

    protected $casts = [
        'date' => 'date',
        'check_in' => 'datetime',
        'check_out' => 'datetime',
        'lat_in' => 'float',
        'lng_in' => 'float',
        'lat_out' => 'float',
        'lng_out' => 'float',
        'distance_in' => 'integer',
        'late_minutes' => 'integer',
        'worked_minutes' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
