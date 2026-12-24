<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Approval extends BaseModel
{
    protected $table = 'approvals';

    protected $attributes = [
        'level' => 1,
        'status' => 'menunggu',
    ];

    protected bool $audit = false;

    protected $casts = [
        'level' => 'integer',
        'decided_at' => 'datetime',
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function decidedByRef(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
