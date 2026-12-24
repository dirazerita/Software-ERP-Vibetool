<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Configuration extends BaseModel
{
    protected $table = 'configurations';

    protected $attributes = [
        'qty' => 1,
        'price' => 0,
        'cost' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'answers' => 'array',
        'qty' => 'float',
        'price' => 'float',
        'cost' => 'float',
        'materials' => 'array',
        'steps' => 'array',
    ];

    public function configurator(): BelongsTo
    {
        return $this->belongsTo(Configurator::class, 'configurator_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
