<?php

namespace App\Models;

class WorkCenter extends BaseModel
{
    protected $table = 'work_centers';

    protected $casts = [
        'hours_per_day' => 'float',
        'cost_per_hour' => 'float',
        'overhead_per_hour' => 'float',
        'efficiency' => 'float',
        'is_active' => 'boolean',
    ];
}
