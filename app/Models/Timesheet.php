<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Timesheet extends BaseModel
{
    protected $table = 'timesheets';

    protected $attributes = [
        'billable' => true,
        'rate' => 0,
        'cost' => 0,
        'status' => 'menunggu',
    ];

    protected $casts = [
        'date' => 'date',
        'hours' => 'float',
        'billable' => 'boolean',
        'rate' => 'float',
        'cost' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
