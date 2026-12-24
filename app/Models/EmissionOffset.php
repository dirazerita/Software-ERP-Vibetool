<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmissionOffset extends BaseModel
{
    protected $table = 'emission_offsets';

    protected $attributes = [
        'price' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'tons' => 'float',
        'price' => 'float',
        'retired_at' => 'date',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
