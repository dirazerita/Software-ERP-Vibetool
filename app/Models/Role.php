<?php

namespace App\Models;

class Role extends BaseModel
{
    protected $table = 'roles';

    protected $casts = [
        'permissions' => 'array',
    ];
}
