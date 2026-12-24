<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends BaseModel
{
    protected $table = 'payroll_runs';

    protected $attributes = [
        'kind' => 'bulanan',
        'status' => 'draft',
        'gross' => 0,
        'deductions' => 0,
        'employer_cost' => 0,
        'net' => 0,
        'employees_count' => 0,
    ];

    protected $casts = [
        'date' => 'date',
        'gross' => 'float',
        'deductions' => 'float',
        'employer_cost' => 'float',
        'net' => 'float',
        'employees_count' => 'integer',
    ];

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'journal_id');
    }

    public function paymentJournal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'payment_journal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'payroll_run_id');
    }
}
