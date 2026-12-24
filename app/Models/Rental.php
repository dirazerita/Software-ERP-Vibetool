<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rental extends BaseModel
{
    protected $table = 'rentals';

    protected $attributes = [
        'deposit' => 0,
        'total' => 0,
        'penalty' => 0,
        'penalty_per_day' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'returned_at' => 'date',
        'deposit' => 'float',
        'total' => 'float',
        'penalty' => 'float',
        'penalty_per_day' => 'float',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RentalLine::class, 'rental_id');
    }
}
