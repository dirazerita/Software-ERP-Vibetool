<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends BaseModel
{
    protected $table = 'employees';

    protected $casts = [
        'birth_date' => 'date',
        'joined_at' => 'date',
        'contract_ends_at' => 'date',
        'resigned_at' => 'date',
        'base_salary' => 'float',
        'allowance' => 'float',
        'meal_per_day' => 'float',
        'hourly_cost' => 'float',
        'bpjs_health' => 'boolean',
        'bpjs_jht' => 'boolean',
        'bpjs_jp' => 'boolean',
        'leave_quota' => 'integer',
        'is_sales' => 'boolean',
        'custom' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(EmployeeComponent::class, 'employee_id');
    }
}
