<?php

namespace App\Models;

class Automation extends BaseModel
{
    protected $table = 'automations';

    protected $attributes = [
        'is_active' => true,
        'run_count' => 0,
    ];

    protected $casts = [
        'params' => 'array',
        'is_active' => 'boolean',
        'run_count' => 'integer',
        'last_run_at' => 'datetime',
    ];
}
