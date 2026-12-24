<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IotDevice extends BaseModel
{
    protected $table = 'iot_devices';

    protected array $randomTokens = ['token'];

    protected $attributes = [
        'kind' => 'mesin',
        'is_active' => true,
    ];

    protected $casts = [
        'state' => 'array',
        'limits' => 'array',
        'last_seen_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(IotReading::class, 'iot_device_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(IotAlert::class, 'iot_device_id');
    }

    /** Alat dianggap tersambung bila mengirim data dalam lima menit terakhir. */
    public function online(): bool
    {
        return $this->last_seen_at && $this->last_seen_at > now()->subMinutes(5);
    }
}
