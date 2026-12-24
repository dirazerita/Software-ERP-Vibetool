<?php

namespace App\Models;

/** Tarif kurir sendiri atau kontrak, dipakai saat membandingkan ongkos kirim. */
class CourierRate extends BaseModel
{
    protected $table = 'courier_rates';

    protected $attributes = [
        'first_kg' => 0,
        'next_kg' => 0,
        'min_kg' => 1,
        'is_active' => true,
    ];

    protected $casts = [
        'first_kg' => 'float',
        'next_kg' => 'float',
        'min_kg' => 'float',
        'is_active' => 'boolean',
    ];
}
