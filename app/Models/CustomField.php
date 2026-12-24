<?php

namespace App\Models;

class CustomField extends BaseModel
{
    protected $table = 'custom_fields';

    protected $casts = [
        'options' => 'array',
        'required' => 'boolean',
        'show_in_table' => 'boolean',
    ];
}
