<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionOrder extends BaseModel
{
    protected $table = 'production_orders';

    protected $attributes = [
        'qty_produced' => 0,
        'qty_scrap' => 0,
        'status' => 'draft',
        'kind' => 'produksi',
        'priority' => 3,
        'material_cost' => 0,
        'labor_cost' => 0,
        'overhead_cost' => 0,
        'subcontract_cost' => 0,
        'unit_cost' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'qty_produced' => 'float',
        'qty_scrap' => 'float',
        'planned_start' => 'date',
        'planned_end' => 'date',
        'due_date' => 'date',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'priority' => 'integer',
        'material_cost' => 'float',
        'labor_cost' => 'float',
        'overhead_cost' => 'float',
        'subcontract_cost' => 'float',
        'unit_cost' => 'float',
        'custom' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function outputWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'output_warehouse_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'vendor_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'parent_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function productionMaterials(): HasMany
    {
        return $this->hasMany(ProductionMaterial::class, 'production_order_id');
    }

    public function productionOperations(): HasMany
    {
        return $this->hasMany(ProductionOperation::class, 'production_order_id');
    }
}
