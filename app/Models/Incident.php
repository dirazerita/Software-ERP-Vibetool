<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Incident extends BaseModel
{
    protected $table = 'incidents';

    protected $attributes = [
        'kind' => 'near_miss',
        'lost_days' => 0,
        'cost' => 0,
        'status' => 'terbuka',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'lost_days' => 'integer',
        'cost' => 'float',
        'reported_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(IncidentAction::class, 'incident_id');
    }
}
