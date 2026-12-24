<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodClosing extends BaseModel
{
    protected $table = 'period_closings';

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
    ];

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
