<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalRule extends BaseModel
{
    protected $table = 'approval_rules';

    protected $attributes = [
        'min_amount' => 0,
        'level' => 1,
        'is_active' => true,
    ];

    protected $casts = [
        'min_amount' => 'float',
        'level' => 'integer',
        'is_active' => 'boolean',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
