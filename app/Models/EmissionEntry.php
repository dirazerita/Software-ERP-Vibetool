<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmissionEntry extends BaseModel
{
    protected $table = 'emission_entries';

    protected $attributes = [
        'scope' => 1,
        'factor' => 0,
        'co2e' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'scope' => 'integer',
        'qty' => 'float',
        'factor' => 'float',
        'co2e' => 'float',
    ];

    public function emissionFactor(): BelongsTo
    {
        return $this->belongsTo(EmissionFactor::class, 'emission_factor_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
