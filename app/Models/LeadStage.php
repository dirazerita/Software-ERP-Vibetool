<?php

namespace App\Models;

class LeadStage extends BaseModel
{
    protected $table = 'lead_stages';

    protected $casts = [
        'position' => 'integer',
        'probability' => 'integer',
    ];
}
