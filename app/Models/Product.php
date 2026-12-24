<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends BaseModel
{
    protected $table = 'products';

    protected $casts = [
        'sale_price' => 'float',
        'min_price' => 'float',
        'cost' => 'float',
        'min_stock' => 'float',
        'reorder_qty' => 'float',
        'lead_days' => 'integer',
        'attributes' => 'array',
        'is_sold' => 'boolean',
        'is_purchased' => 'boolean',
        'is_manufactured' => 'boolean',
        'is_active' => 'boolean',
        'shop_visible' => 'boolean',
        'weight' => 'float',
        'warranty_months' => 'integer',
        'qc_required' => 'boolean',
        'qty_on_hand' => 'float',
        'stock_value' => 'float',
        'custom' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function purchaseTax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'purchase_tax_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'vendor_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(ProductUnit::class, 'product_id');
    }

    public function kits(): HasMany
    {
        return $this->hasMany(ProductKit::class, 'product_id');
    }
}
