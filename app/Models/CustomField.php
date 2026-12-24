<?php

namespace App\Models;

class CustomField extends BaseModel
{
    protected $table = 'custom_fields';

    protected $attributes = [
        'type' => 'text',
        'required' => false,
        'show_in_table' => false,
    ];

    protected $casts = [
        'options' => 'array',
        'required' => 'boolean',
        'show_in_table' => 'boolean',
    ];
}
