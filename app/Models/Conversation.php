<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu percakapan dengan satu orang di satu saluran. */
class Conversation extends BaseModel
{
    protected $table = 'conversations';

    protected bool $audit = false;

    protected $attributes = [
        'status' => 'terbuka',
        'unread' => 0,
    ];

    protected $casts = [
        'unread' => 'integer',
        'last_message_at' => 'datetime',
        'last_in_at' => 'datetime',
        'meta' => 'array',
        'tags' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function marketplaceShop(): BelongsTo
    {
        return $this->belongsTo(MarketplaceShop::class, 'marketplace_shop_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class, 'conversation_id');
    }
}
