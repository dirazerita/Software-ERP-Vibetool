<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vehicle extends BaseModel
{
    protected $table = 'vehicles';

    protected $attributes = [
        'odometer' => 0,
        'status' => 'aktif',
    ];

    protected $casts = [
        'year' => 'integer',
        'odometer' => 'integer',
        'capacity' => 'float',
        'tax_due' => 'date',
        'kir_due' => 'date',
        'insurance_due' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function emissionFactor(): BelongsTo
    {
        return $this->belongsTo(EmissionFactor::class, 'emission_factor_id');
    }
}
