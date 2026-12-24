<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends BaseModel
{
    protected $table = 'assets';

    protected $attributes = [
        'salvage' => 0,
        'life_months' => 48,
        'method' => 'garis_lurus',
        'accumulated' => 0,
        'status' => 'aktif',
    ];

    protected $casts = [
        'acquired_at' => 'date',
        'cost' => 'float',
        'salvage' => 'float',
        'life_months' => 'integer',
        'accumulated' => 'float',
        'insured_until' => 'date',
        'disposed_at' => 'date',
        'disposal_value' => 'float',
        'custom' => 'array',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function accumAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accum_account_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class, 'asset_id');
    }
}
