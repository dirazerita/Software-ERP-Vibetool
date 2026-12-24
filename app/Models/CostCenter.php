<?php

namespace App\Models;

class CostCenter extends BaseModel
{
    protected $table = 'cost_centers';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
