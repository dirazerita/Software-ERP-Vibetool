<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Titip jual. Keluar: barang kita di toko mitra. Masuk: barang mitra di toko kita. */
class Consignment extends BaseModel
{
    protected $table = 'consignments';

    protected $attributes = [
        'commission' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'commission' => 'float',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConsignmentLine::class, 'consignment_id');
    }
}
