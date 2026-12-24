<?php

namespace App\Models;

class LeaveType extends BaseModel
{
    protected $table = 'leave_types';

    protected $attributes = [
        'deduct_quota' => true,
        'is_paid' => true,
    ];

    protected $casts = [
        'deduct_quota' => 'boolean',
        'is_paid' => 'boolean',
        'max_days' => 'integer',
    ];
}
