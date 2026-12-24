<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IotAlert extends BaseModel
{
    protected $table = 'iot_alerts';

    protected $attributes = [
        'value' => 0,
        'status' => 'baru',
    ];

    protected $casts = [
        'value' => 'float',
        'handled_at' => 'datetime',
    ];

    public function iotDevice(): BelongsTo
    {
        return $this->belongsTo(IotDevice::class, 'iot_device_id');
    }

    public function maintenanceOrder(): BelongsTo
    {
        return $this->belongsTo(MaintenanceOrder::class, 'maintenance_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
