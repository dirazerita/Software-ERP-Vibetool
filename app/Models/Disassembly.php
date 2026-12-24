<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu barang jadi dibongkar menjadi komponennya. */
class Disassembly extends BaseModel
{
    protected $table = 'disassemblies';

    protected $attributes = [
        'qty' => 1,
        'status' => 'draft',
        'cost' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'qty' => 'float',
        'cost' => 'float',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DisassemblyLine::class, 'disassembly_id');
    }
}
