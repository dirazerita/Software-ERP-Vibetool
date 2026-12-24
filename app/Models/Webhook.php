<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Webhook extends BaseModel
{
    protected $table = 'webhooks';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
    ];

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'webhook_id');
    }
}
