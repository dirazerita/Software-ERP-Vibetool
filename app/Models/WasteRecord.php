<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WasteRecord extends BaseModel
{
    protected $table = 'waste_records';

    protected $attributes = [
        'direction' => 'masuk',
        'unit' => 'kg',
    ];

    protected $casts = [
        'date' => 'date',
        'qty' => 'float',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
