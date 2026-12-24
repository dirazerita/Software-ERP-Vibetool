<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingReceipt extends BaseModel
{
    protected $table = 'billing_receipts';

    protected $attributes = [
        'status' => 'draft',
        'total' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'collect_date' => 'date',
        'total' => 'float',
        'document_ids' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
