<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EngineeringChange extends BaseModel
{
    protected $table = 'engineering_changes';

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $casts = [
        'changes' => 'array',
        'applied_at' => 'datetime',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function newBom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'new_bom_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
