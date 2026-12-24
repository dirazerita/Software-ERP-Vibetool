<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveRequest extends BaseModel
{
    protected $table = 'leave_requests';

    protected $attributes = [
        'days' => 1,
        'status' => 'menunggu',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'days' => 'integer',
        'approved_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function approvedByRef(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
