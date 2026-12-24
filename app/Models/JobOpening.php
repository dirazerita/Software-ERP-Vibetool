<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOpening extends BaseModel
{
    protected $table = 'job_openings';

    protected $attributes = [
        'quota' => 1,
        'status' => 'dibuka',
    ];

    protected $casts = [
        'quota' => 'integer',
        'closes_at' => 'date',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    protected static function booted(): void
    {
        parent::booted();
        static::creating(fn (self $m) => $m->slug ??= \Illuminate\Support\Str::slug($m->title).'-'.strtolower(\Illuminate\Support\Str::random(4)));
    }
}
