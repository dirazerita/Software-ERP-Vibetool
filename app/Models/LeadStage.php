<?php

namespace App\Models;

class LeadStage extends BaseModel
{
    protected $table = 'lead_stages';

    protected $attributes = [
        'position' => 0,
        'probability' => 0,
        'kind' => 'terbuka',
    ];

    protected $casts = [
        'position' => 'integer',
        'probability' => 'integer',
    ];
}
