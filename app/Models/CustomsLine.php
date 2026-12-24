<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomsLine extends LineModel
{
    protected $table = 'customs_lines';

    protected $attributes = [
        'value' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'value' => 'float',
    ];

    public function customsDocument(): BelongsTo
    {
        return $this->belongsTo(CustomsDocument::class, 'customs_document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
