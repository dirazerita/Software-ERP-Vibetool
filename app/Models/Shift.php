<?php

namespace App\Models;

class Shift extends BaseModel
{
    protected $table = 'shifts';

    protected $attributes = [
        'starts' => '08:00',
        'ends' => '17:00',
        'tolerance_minutes' => 10,
        'break_minutes' => 60,
        'is_night' => false,
    ];

    protected $casts = [
        'tolerance_minutes' => 'integer',
        'break_minutes' => 'integer',
        'is_night' => 'boolean',
    ];
}
