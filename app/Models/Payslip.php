<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payslip extends BaseModel
{
    protected $table = 'payslips';

    protected $attributes = [
        'gross' => 0,
        'taxable' => 0,
        'pph21' => 0,
        'ter_rate' => 0,
        'bpjs_employee' => 0,
        'bpjs_employer' => 0,
        'loan_deduction' => 0,
        'absence_deduction' => 0,
        'overtime' => 0,
        'deductions' => 0,
        'net' => 0,
        'days_worked' => 0,
    ];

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
