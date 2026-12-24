<?php

namespace App\Models;

class LeaveType extends BaseModel
{
    protected $table = 'leave_types';

    protected $casts = [
        'deduct_quota' => 'boolean',
        'is_paid' => 'boolean',
        'max_days' => 'integer',
    ];
}
