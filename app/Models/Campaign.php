<?php

namespace App\Models;

class Campaign extends BaseModel
{
    protected $table = 'campaigns';

    protected $attributes = [
        'channel' => 'email',
        'segment' => 'semua',
        'status' => 'draft',
        'recipients' => 0,
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'recipients' => 'integer',
    ];
}
