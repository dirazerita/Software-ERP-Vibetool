<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMilestone extends LineModel
{
    protected $table = 'project_milestones';

    protected $attributes = [
        'percent' => 0,
        'amount' => 0,
        'progress_required' => 0,
        'status' => 'belum',
    ];

    protected $casts = [
        'percent' => 'float',
        'amount' => 'float',
        'due_date' => 'date',
        'progress_required' => 'float',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
