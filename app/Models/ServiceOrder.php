<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceOrder extends BaseModel
{
    protected $table = 'service_orders';

    protected $attributes = [
        'status' => 'dijadwalkan',
        'fee' => 0,
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'checklist' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'fee' => 'float',
        'custom' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(ServiceOrderPart::class, 'service_order_id');
    }
}
