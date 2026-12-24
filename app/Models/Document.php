<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends BaseModel
{
    protected $table = 'documents';

    protected array $randomTokens = ['token'];

    protected $attributes = [
        'currency' => 'IDR',
        'rate' => 1,
        'status' => 'draft',
        'subtotal' => 0,
        'discount_amount' => 0,
        'discount_total' => 0,
        'dpp' => 0,
        'tax_total' => 0,
        'shipping' => 0,
        'total' => 0,
        'paid' => 0,
        'dp_applied' => 0,
        'is_dp' => false,
        'update_stock' => false,
        'tax_inclusive' => false,
    ];

    protected $casts = [
        'date' => 'date',
        'due_date' => 'date',
        'rate' => 'float',
        'subtotal' => 'float',
        'discount_amount' => 'float',
        'discount_total' => 'float',
        'dpp' => 'float',
        'tax_total' => 'float',
        'shipping' => 'float',
        'total' => 'float',
        'paid' => 'float',
        'dp_applied' => 'float',
        'is_dp' => 'boolean',
        'update_stock' => 'boolean',
        'tax_inclusive' => 'boolean',
        'posted_at' => 'datetime',
        'meta' => 'array',
        'custom' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function costCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'cost_center_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'salesperson_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class, 'pos_session_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DocumentLine::class, 'document_id');
    }
}
