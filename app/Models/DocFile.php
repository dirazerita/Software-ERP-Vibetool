<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocFile extends BaseModel
{
    protected $table = 'doc_files';

    protected $attributes = [
        'version' => 1,
    ];

    protected $casts = [
        'version' => 'integer',
        'expires_at' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
