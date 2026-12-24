<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends BaseModel
{
    protected $table = 'tasks';

    protected $attributes = [
        'status' => 'rencana',
        'priority' => 'sedang',
        'progress' => 0,
        'estimate_hours' => 0,
        'weight' => 1,
        'position' => 0,
    ];

    protected $casts = [
        'starts_at' => 'date',
        'due_date' => 'date',
        'progress' => 'integer',
        'estimate_hours' => 'float',
        'weight' => 'float',
        'position' => 'integer',
        'done_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function dependsOnRef(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'depends_on');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
