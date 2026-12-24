<?php

namespace App\Models;

class CostCenter extends BaseModel
{
    protected $table = 'cost_centers';

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
