<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomOperation extends LineModel
{
    protected $table = 'bom_operations';

    protected $attributes = [
        'sequence' => 1,
        'setup_minutes' => 0,
        'minutes' => 0,
    ];

    protected $casts = [
        'sequence' => 'integer',
        'setup_minutes' => 'float',
        'minutes' => 'float',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id');
    }
}
