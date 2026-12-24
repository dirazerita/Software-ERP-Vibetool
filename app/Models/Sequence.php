<?php

namespace App\Models;

class Sequence extends BaseModel
{
    protected $table = 'sequences';

    protected bool $audit = false;

    protected $casts = [
        'last' => 'integer',
    ];
}
