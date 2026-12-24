<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorRating extends BaseModel
{
    protected $table = 'vendor_ratings';

    protected $casts = [
        'date' => 'date',
        'quality' => 'integer',
        'delivery' => 'integer',
        'price' => 'integer',
        'service' => 'integer',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
