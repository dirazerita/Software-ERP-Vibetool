<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Location extends BaseModel
{
    protected $table = 'locations';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
