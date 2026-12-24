<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends LineModel
{
    protected $table = 'webhook_deliveries';

    protected $attributes = [
        'attempts' => 0,
    ];

    protected $casts = [
        'payload' => 'array',
        'status_code' => 'integer',
        'attempts' => 'integer',
    ];

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class, 'webhook_id');
    }
}
