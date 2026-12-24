<?php

namespace App\Models;

/** Bagian dapur, misalnya dapur panas, minuman, atau kue. */
class KitchenStation extends BaseModel
{
    protected $table = 'kitchen_stations';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'category_ids' => 'array',
        'is_active' => 'boolean',
    ];
}
