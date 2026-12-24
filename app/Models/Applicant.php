<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Applicant extends BaseModel
{
    protected $table = 'applicants';

    protected $attributes = [
        'stage' => 'baru',
        'rating' => 0,
    ];

    protected $casts = [
        'rating' => 'integer',
        'interview_at' => 'datetime',
    ];

    public function jobOpening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
