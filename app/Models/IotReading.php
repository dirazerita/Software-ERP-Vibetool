<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IotReading extends BaseModel
{
    protected $table = 'iot_readings';

    protected bool $audit = false;

    protected $attributes = [
        'value' => 0,
    ];

    protected $casts = [
        'value' => 'float',
        'at' => 'datetime',
    ];

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IotDevice::class, 'iot_device_id');
    }
}
