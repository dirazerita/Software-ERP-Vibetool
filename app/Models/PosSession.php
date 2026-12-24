<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSession extends BaseModel
{
    protected $table = 'pos_sessions';

    protected $attributes = [
        'opening_cash' => 0,
        'expected_cash' => 0,
        'status' => 'buka',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'float',
        'expected_cash' => 'float',
        'closing_cash' => 'float',
    ];

    public function posRegister(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'pos_register_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
