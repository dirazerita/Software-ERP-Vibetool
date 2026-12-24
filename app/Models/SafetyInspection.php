<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafetyInspection extends BaseModel
{
    protected $table = 'safety_inspections';

    protected $attributes = [
        'score' => 0,
        'status' => 'selesai',
    ];

    protected $casts = [
        'date' => 'date',
        'items' => 'array',
        'score' => 'float',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
