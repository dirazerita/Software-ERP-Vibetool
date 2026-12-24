<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appraisal extends BaseModel
{
    protected $table = 'appraisals';

    protected $attributes = [
        'score' => 0,
        'status' => 'draft',
    ];

    protected $casts = [
        'items' => 'array',
        'score' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
