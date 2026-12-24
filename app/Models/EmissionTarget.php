<?php

namespace App\Models;

class EmissionTarget extends BaseModel
{
    protected $table = 'emission_targets';

    protected $casts = [
        'year' => 'integer',
        'co2e' => 'float',
    ];
}
