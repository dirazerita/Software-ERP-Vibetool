<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends BaseModel
{
    protected $table = 'products';

    protected $attributes = [
        'type' => 'stok',
        'sale_price' => 0,
        'min_price' => 0,
        'cost' => 0,
        'tracking' => 'tidak',
        'valuation' => 'rata',
        'min_stock' => 0,
        'reorder_qty' => 0,
        'lead_days' => 0,
        'is_sold' => true,
        'is_purchased' => true,
        'is_manufactured' => false,
        'is_active' => true,
        'shop_visible' => false,
        'warranty_months' => 0,
        'qc_required' => false,
        'qty_on_hand' => 0,
        'stock_value' => 0,
    ];

    protected $casts = [
        'co2e' => 'float',
        'sale_price' => 'float',
        'min_price' => 'float',
        'cost' => 'float',
        'min_stock' => 'float',
        'reorder_qty' => 'float',
        'lead_days' => 'integer',
        'variant' => 'array',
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

    /** Pemilik barang titipan (konsinyasi masuk). */
    public function consignor(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'consignor_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'vendor_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_id');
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
