<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryRoute extends BaseModel
{
    protected $table = 'delivery_routes';

    protected array $randomTokens = ['token'];

    protected $attributes = [
        'start_time' => '08:00',
        'distance' => 0,
        'minutes' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'date' => 'date',
        'start_lat' => 'float',
        'start_lng' => 'float',
        'max_weight' => 'float',
        'distance' => 'float',
        'minutes' => 'integer',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(DeliveryStop::class, 'delivery_route_id');
    }
}
