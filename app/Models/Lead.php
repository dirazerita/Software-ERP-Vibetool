<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends BaseModel
{
    protected $table = 'leads';

    protected $attributes = [
        'expected_revenue' => 0,
        'probability' => 10,
        'position' => 0,
    ];

    protected $casts = [
        'expected_revenue' => 'float',
        'probability' => 'integer',
        'next_action_at' => 'datetime',
        'closed_at' => 'datetime',
        'position' => 'integer',
        'custom' => 'array',
    ];

    public function leadStage(): BelongsTo
    {
        return $this->belongsTo(LeadStage::class, 'lead_stage_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }
}
