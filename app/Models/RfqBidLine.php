<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqBidLine extends LineModel
{
    protected $table = 'rfq_bid_lines';

    protected $attributes = [
        'price' => 0,
        'qty' => 0,
    ];

    protected $casts = [
        'price' => 'float',
        'qty' => 'float',
    ];

    public function rfqBid(): BelongsTo
    {
        return $this->belongsTo(RfqBid::class, 'rfq_bid_id');
    }

    public function documentLine(): BelongsTo
    {
        return $this->belongsTo(DocumentLine::class, 'document_line_id');
    }
}
