<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Barang yang dibuat menurut pilihan pelanggan: pertanyaan, aturan, harga, bahan, dan prosesnya. */
class Configurator extends BaseModel
{
    protected $table = 'configurators';

    protected $attributes = [
        'base_price' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'base_price' => 'float',
        'questions' => 'array',
        'options' => 'array',
        'rules' => 'array',
        'components' => 'array',
        'operations' => 'array',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
