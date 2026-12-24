<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectBudget extends LineModel
{
    protected $table = 'project_budgets';

    protected $attributes = [
        'kind' => 'material',
        'qty' => 1,
        'price' => 0,
        'total' => 0,
    ];

    protected $casts = [
        'qty' => 'float',
        'price' => 'float',
        'total' => 'float',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }
}
