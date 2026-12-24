<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationMessage extends BaseModel
{
    protected $table = 'conversation_messages';

    protected bool $audit = false;

    protected $attributes = [
        'direction' => 'masuk',
        'status' => 'diterima',
    ];

    protected $casts = [
        'at' => 'datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
