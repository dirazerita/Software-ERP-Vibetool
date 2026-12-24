<?php

namespace App\Models;

class Branch extends BaseModel
{
    protected $table = 'branches';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
