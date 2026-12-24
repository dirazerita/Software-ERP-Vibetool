<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Warehouse extends BaseModel
{
    protected $table = 'warehouses';

    protected $attributes = [
        'kind' => 'normal',
        'is_active' => true,
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }
}
