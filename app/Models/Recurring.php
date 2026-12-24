<?php

namespace App\Models;

class Recurring extends BaseModel
{
    protected $table = 'recurrings';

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
