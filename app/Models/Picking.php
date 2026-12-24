<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Picking extends BaseModel
{
    protected $table = 'pickings';

    protected $attributes = [
        'status' => 'draft',
        'packages' => 1,
    ];

    protected $casts = [
        'packages' => 'integer',
        'weight' => 'float',
        'done_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assignee_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PickingLine::class, 'picking_id');
    }
}
