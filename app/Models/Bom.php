<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bom extends BaseModel
{
    protected $table = 'boms';

    protected $attributes = [
        'version' => 1,
        'qty' => 1,
        'kind' => 'produksi',
        'subcontract_cost' => 0,
        'is_active' => true,
    ];

    protected $casts = [
        'version' => 'integer',
        'qty' => 'float',
        'subcontract_cost' => 'float',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'vendor_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BomLine::class, 'bom_id');
    }

    public function operations(): HasMany
    {
        return $this->hasMany(BomOperation::class, 'bom_id');
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(BomOutput::class, 'bom_id');
    }
}
