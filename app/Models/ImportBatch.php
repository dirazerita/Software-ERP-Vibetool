<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends BaseModel
{
    protected $table = 'import_batches';

    protected $attributes = [
        'total' => 0,
        'success' => 0,
        'failed' => 0,
    ];

    protected bool $audit = false;

    protected $casts = [
        'total' => 'integer',
        'success' => 'integer',
        'failed' => 'integer',
        'errors' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
