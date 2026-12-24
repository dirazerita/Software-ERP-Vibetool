<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PpeIssue extends BaseModel
{
    protected $table = 'ppe_issues';

    protected $attributes = [
        'qty' => 1,
    ];

    protected $casts = [
        'date' => 'date',
        'qty' => 'float',
        'expires_at' => 'date',
        'returned_at' => 'date',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
