<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class EmissionFactor extends BaseModel
{
    protected $table = 'emission_factors';

    protected $attributes = [
        'scope' => 1,
        'is_active' => true,
    ];

    protected $casts = [
        'scope' => 'integer',
        'factor' => 'float',
        'is_active' => 'boolean',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(EmissionEntry::class, 'emission_factor_id');
    }
}
