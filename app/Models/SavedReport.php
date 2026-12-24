<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedReport extends BaseModel
{
    protected $table = 'saved_reports';

    protected $attributes = [
        'aggregate' => 'sum',
        'chart' => 'tabel',
    ];

    protected $casts = [
        'columns' => 'array',
        'date_from' => 'date',
        'date_to' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
