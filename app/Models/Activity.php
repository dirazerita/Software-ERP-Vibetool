<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Activity extends BaseModel
{
    protected $table = 'activities';

    protected $attributes = [
        'kind' => 'tugas',
    ];

    protected $casts = [
        'due_at' => 'datetime',
        'done_at' => 'datetime',
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
