<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu data di aplikasi buatan pengguna. */
class StudioRecord extends BaseModel
{
    protected $table = 'studio_records';

    protected $attributes = [
        'source' => 'pengguna',
    ];

    protected $casts = [
        'data' => 'array',
    ];

    public function studioModule(): BelongsTo
    {
        return $this->belongsTo(StudioModule::class, 'studio_module_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
