<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;

class OutboxMessage extends BaseModel
{
    protected $table = 'outbox_messages';

    protected $attributes = [
        'status' => 'antre',
    ];

    protected bool $audit = false;

    protected $casts = [
        'sent_at' => 'datetime',
        'campaign_id' => 'integer',
    ];

    public function related(): MorphTo
    {
        return $this->morphTo();
    }
}
