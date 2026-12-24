<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Position extends BaseModel
{
    protected $table = 'positions';

    protected $attributes = [
        'level' => 1,
    ];

    protected $casts = [
        'level' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
