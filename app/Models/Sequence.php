<?php

namespace App\Models;

class Sequence extends BaseModel
{
    protected $table = 'sequences';

    protected $attributes = [
        'last' => 0,
    ];

    protected bool $audit = false;

    protected $casts = [
        'last' => 'integer',
    ];
}
