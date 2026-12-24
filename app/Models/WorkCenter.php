<?php

namespace App\Models;

class WorkCenter extends BaseModel
{
    protected $table = 'work_centers';

    protected $attributes = [
        'hours_per_day' => 8,
        'cost_per_hour' => 0,
        'overhead_per_hour' => 0,
        'efficiency' => 100,
        'is_active' => true,
        'shift_start' => '08:00',
        'slots' => 1,
    ];

    protected $casts = [
        'hours_per_day' => 'float',
        'cost_per_hour' => 'float',
        'overhead_per_hour' => 'float',
        'efficiency' => 'float',
        'slots' => 'integer',
        'kwh_per_hour' => 'float',
        'is_active' => 'boolean',
    ];
}
