<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenueRecognition extends BaseModel
{
    protected $table = 'revenue_recognitions';

    protected $casts = [
        'date' => 'date',
        'amount' => 'float',
    ];

    public function revenueObligation(): BelongsTo
    {
        return $this->belongsTo(RevenueObligation::class, 'revenue_obligation_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }
}
