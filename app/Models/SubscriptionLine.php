<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionLine extends LineModel
{
    protected $table = 'subscription_lines';

    protected $attributes = [
        'qty' => 1,
        'price' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'price' => 'float',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }
}
