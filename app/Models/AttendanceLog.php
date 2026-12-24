<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceLog extends BaseModel
{
    protected $table = 'attendance_logs';

    protected bool $audit = false;

    protected $attributes = ['status' => 'dicatat'];

    protected $casts = ['at' => 'datetime'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
