<?php

namespace App\Models;

/** Pilihan tambahan menu, misalnya tingkat pedas atau topping berbayar. */
class ModifierGroup extends BaseModel
{
    protected $table = 'modifier_groups';

    protected $attributes = [
        'min_pick' => 0,
        'max_pick' => 1,
        'is_active' => true,
    ];

    protected $casts = [
        'product_ids' => 'array',
        'category_ids' => 'array',
        'min_pick' => 'integer',
        'max_pick' => 'integer',
        'options' => 'array',
        'is_active' => 'boolean',
    ];
}
