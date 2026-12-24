<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Budget extends BaseModel
{
    protected $table = 'budgets';

    protected $attributes = [
        'total' => 0,
        'block_over' => false,
    ];

    protected $casts = [
        'year' => 'integer',
        'months' => 'array',
        'total' => 'float',
        'block_over' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
