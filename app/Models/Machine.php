<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Machine extends BaseModel
{
    protected $table = 'machines';

    protected $casts = [
        'interval_days' => 'integer',
        'last_service_at' => 'date',
        'next_service_at' => 'date',
    ];

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}
