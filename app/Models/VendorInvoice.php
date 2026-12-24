<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorInvoice extends BaseModel
{
    protected $table = 'vendor_invoices';

    protected $attributes = ['status' => 'menunggu'];

    protected $casts = ['date' => 'date', 'amount' => 'float'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'order_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
