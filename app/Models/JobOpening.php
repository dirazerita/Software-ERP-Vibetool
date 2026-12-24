<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOpening extends BaseModel
{
    protected $table = 'job_openings';

    protected $casts = [
        'quota' => 'integer',
        'closes_at' => 'date',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
