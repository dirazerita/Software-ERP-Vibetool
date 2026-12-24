<?php

namespace App\Models;

class Branch extends BaseModel
{
    protected $table = 'branches';

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
