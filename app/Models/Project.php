<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends BaseModel
{
    protected $table = 'projects';

    protected $attributes = [
        'contract_value' => 0,
        'budget' => 0,
        'retention_pct' => 0,
        'progress' => 0,
        'status' => 'berjalan',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at' => 'date',
        'contract_value' => 'float',
        'budget' => 'float',
        'retention_pct' => 'float',
        'progress' => 'float',
        'custom' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(ProjectBudget::class, 'project_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class, 'project_id');
    }
}
