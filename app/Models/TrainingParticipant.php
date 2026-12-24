<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingParticipant extends LineModel
{
    protected $table = 'training_participants';

    protected $attributes = [
        'passed' => false,
    ];

    protected $casts = [
        'score' => 'integer',
        'passed' => 'boolean',
    ];

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class, 'training_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
