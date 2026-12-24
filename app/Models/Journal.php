<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Journal extends BaseModel
{
    protected $table = 'journals';

    protected $attributes = [
        'type' => 'umum',
        'status' => 'posted',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function reversalOfRef(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'reversal_of');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'journal_id');
    }
}
