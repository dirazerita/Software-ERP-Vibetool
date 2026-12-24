<?php

namespace App\Models;

class Holiday extends BaseModel
{
    protected $table = 'holidays';

    protected $casts = [
        'date' => 'date',
    ];
}
