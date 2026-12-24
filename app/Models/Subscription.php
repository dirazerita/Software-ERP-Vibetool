<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends BaseModel
{
    protected $table = 'subscriptions';

    protected $attributes = [
        'interval_months' => 1,
        'status' => 'aktif',
        'auto_post' => true,
        'run_count' => 0,
    ];

    protected $casts = [
        'interval_months' => 'integer',
        'next_date' => 'date',
        'end_date' => 'date',
        'auto_post' => 'boolean',
        'run_count' => 'integer',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SubscriptionLine::class, 'subscription_id');
    }
}
