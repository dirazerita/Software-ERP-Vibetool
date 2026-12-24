<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentLine extends LineModel
{
    protected $table = 'document_lines';

    protected $attributes = [
        'position' => 0,
        'qty' => 1,
        'factor' => 1,
        'price' => 0,
        'discount' => 0,
        'tax_amount' => 0,
        'subtotal' => 0,
        'total' => 0,
        'qty_done' => 0,
        'qty_billed' => 0,
        'cost' => 0,
        'cost_total' => 0,
    ];

    protected $casts = [
        'position' => 'integer',
        'qty' => 'float',
        'factor' => 'float',
        'price' => 'float',
        'discount' => 'float',
        'tax_amount' => 'float',
        'subtotal' => 'float',
        'total' => 'float',
        'qty_done' => 'float',
        'qty_billed' => 'float',
        'expired_at' => 'date',
        'cost' => 'float',
        'cost_total' => 'float',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function sourceLine(): BelongsTo
    {
        return $this->belongsTo(DocumentLine::class, 'source_line_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
}
