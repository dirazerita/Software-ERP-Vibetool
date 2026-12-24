<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxSlip extends BaseModel
{
    protected $table = 'tax_slips';

    protected $attributes = [
        'kind' => 'unifikasi',
        'base' => 0,
        'deemed' => 100,
        'rate' => 0,
        'amount' => 0,
        'document_kind' => 'CommercialInvoice',
        'status' => 'belum',
    ];

    protected $casts = [
        'date' => 'date',
        'document_date' => 'date',
        'base' => 'float',
        'deemed' => 'float',
        'rate' => 'float',
        'amount' => 'float',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }
}
