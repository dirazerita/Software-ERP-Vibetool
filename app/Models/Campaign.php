<?php

namespace App\Models;

class Campaign extends BaseModel
{
    protected $table = 'campaigns';

    protected $casts = [
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'recipients' => 'integer',
    ];
}
