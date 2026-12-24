<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceDevice extends BaseModel
{
    protected $table = 'attendance_devices';

    protected $attributes = ['utc_offset' => 7, 'is_active' => true];

    protected $casts = ['is_active' => 'boolean', 'last_seen_at' => 'datetime'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
