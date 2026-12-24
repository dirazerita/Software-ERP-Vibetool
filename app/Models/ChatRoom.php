<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatRoom extends BaseModel
{
    protected $table = 'chat_rooms';

    protected bool $audit = false;

    protected $attributes = ['kind' => 'grup'];

    protected $casts = ['last_at' => 'datetime'];

    public function members(): HasMany
    {
        return $this->hasMany(ChatMember::class, 'chat_room_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'chat_room_id');
    }
}
