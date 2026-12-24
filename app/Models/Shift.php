<?php

namespace App\Models;

class Shift extends BaseModel
{
    protected $table = 'shifts';

    protected $casts = [
        'tolerance_minutes' => 'integer',
        'break_minutes' => 'integer',
        'is_night' => 'boolean',
    ];
}
