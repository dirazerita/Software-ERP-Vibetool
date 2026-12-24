<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends BaseModel
{
    protected $table = 'payslips';

    protected bool $audit = false;

    protected $casts = [
        'gross' => 'float',
        'taxable' => 'float',
        'pph21' => 'float',
        'ter_rate' => 'float',
        'bpjs_employee' => 'float',
        'bpjs_employer' => 'float',
        'loan_deduction' => 'float',
        'absence_deduction' => 'float',
        'overtime' => 'float',
        'deductions' => 'float',
        'net' => 'float',
        'days_worked' => 'integer',
        'details' => 'array',
    ];

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
