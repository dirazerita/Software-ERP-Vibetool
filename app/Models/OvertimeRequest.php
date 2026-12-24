<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OvertimeRequest extends BaseModel
{
    protected $table = 'overtime_requests';

    protected $attributes = [
        'is_holiday' => false,
        'amount' => 0,
        'status' => 'menunggu',
    ];

    protected $casts = [
        'date' => 'date',
        'hours' => 'float',
        'is_holiday' => 'boolean',
        'amount' => 'float',
        'approved_at' => 'datetime',
        'payslip_id' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function approvedByRef(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
