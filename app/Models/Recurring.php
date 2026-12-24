<?php

namespace App\Models;

class Recurring extends BaseModel
{
    protected $table = 'recurrings';

    protected $attributes = [
        'interval_months' => 1,
        'auto_post' => true,
        'is_active' => true,
        'run_count' => 0,
    ];

    protected $casts = [
        'source_id' => 'integer',
        'interval_months' => 'integer',
        'next_date' => 'date',
        'end_date' => 'date',
        'auto_post' => 'boolean',
        'is_active' => 'boolean',
        'run_count' => 'integer',
    ];
}
