<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contract extends BaseModel
{
    protected $table = 'contracts';

    protected $attributes = [
        'kind' => 'penjualan',
        'value' => 0,
        'notice_days' => 30,
        'status' => 'draft',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'value' => 'float',
        'notice_days' => 'integer',
        'custom' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
