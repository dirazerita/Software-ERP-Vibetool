<?php

namespace App\Models;

class QuickReply extends BaseModel
{
    protected $table = 'quick_replies';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
