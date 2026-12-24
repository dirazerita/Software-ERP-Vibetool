<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AgentTask extends BaseModel
{
    protected $table = 'agent_tasks';

    protected $attributes = [
        'source' => 'pengguna',
        'status' => 'antre',
        'tokens_in' => 0,
        'tokens_out' => 0,
    ];

    protected $casts = [
        'files' => 'array',
        'proposal' => 'array',
        'decided_at' => 'datetime',
        'tokens_in' => 'integer',
        'tokens_out' => 'integer',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function result(): MorphTo
    {
        return $this->morphTo();
    }
}
