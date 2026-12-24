<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessLog extends BaseModel
{
    protected $table = 'access_logs';

    protected bool $audit = false;

    protected $casts = [
        'at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
