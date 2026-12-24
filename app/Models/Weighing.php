<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Weighing extends BaseModel
{
    protected $table = 'weighings';

    protected $attributes = [
        'unit' => 'kg',
        'status' => 'menunggu',
    ];

    protected $casts = [
        'date' => 'date',
        'gross' => 'float',
        'tare' => 'float',
        'net' => 'float',
        'gross_at' => 'datetime',
        'tare_at' => 'datetime',
    ];

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IotDevice::class, 'iot_device_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
