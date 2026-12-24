<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisassemblyLine extends LineModel
{
    protected $table = 'disassembly_lines';

    protected $attributes = [
        'qty' => 0,
        'value' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'share' => 'float',
        'value' => 'float',
    ];

    public function disassembly(): BelongsTo
    {
        return $this->belongsTo(Disassembly::class, 'disassembly_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
