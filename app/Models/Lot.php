<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lot extends BaseModel
{
    protected $table = 'lots';

    protected $attributes = [
        'kind' => 'lot',
    ];

    protected bool $audit = false;

    protected $casts = [
        'made_at' => 'date',
        'expired_at' => 'date',
        'warranty_until' => 'date',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
