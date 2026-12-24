<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code')->nullable();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->index();
            $table->foreignId('manager_id')->nullable()->index();
            $table->foreignId('cost_center_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('department_id')->nullable()->index();
            $table->bigInteger('level')->default(1);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('starts')->default('08:00');
            $table->string('ends')->default('17:00');
            $table->bigInteger('tolerance_minutes')->default(10);
            $table->bigInteger('break_minutes')->default(60);
            $table->boolean('is_night')->default(false);
            $table->timestamps();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code')->index();
            $table->string('name')->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('department_id')->nullable()->index();
            $table->foreignId('position_id')->nullable()->index();
            $table->foreignId('manager_id')->nullable()->index();
            $table->foreignId('shift_id')->nullable()->index();
            $table->string('gender')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('nik')->nullable();
            $table->string('npwp')->nullable();
            $table->string('ptkp')->default('TK/0');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->date('joined_at')->nullable();
            $table->string('contract_type')->default('tetap');
            $table->date('contract_ends_at')->nullable();
            $table->date('resigned_at')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_number')->nullable();
            $table->string('bank_holder')->nullable();
            $table->decimal('base_salary', 20, 2)->default(0);
            $table->decimal('allowance', 20, 2)->default(0);
            $table->decimal('meal_per_day', 20, 2)->default(0);
            $table->decimal('hourly_cost', 20, 2)->default(0);
            $table->boolean('bpjs_health')->default(true);
            $table->boolean('bpjs_jht')->default(true);
            $table->boolean('bpjs_jp')->default(true);
            $table->bigInteger('leave_quota')->default(12);
            $table->boolean('is_sales')->default(false);
            $table->string('status')->default('aktif');
            $table->string('photo')->nullable();
            $table->string('pin')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->date('date');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('date')->index();
            $table->dateTime('check_in')->nullable();
            $table->dateTime('check_out')->nullable();
            $table->double('lat_in')->nullable();
            $table->double('lng_in')->nullable();
            $table->double('lat_out')->nullable();
            $table->double('lng_out')->nullable();
            $table->bigInteger('distance_in')->nullable();
            $table->string('status')->default('hadir');
            $table->bigInteger('late_minutes')->default(0);
            $table->bigInteger('worked_minutes')->default(0);
            $table->string('source')->default('web');
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('deduct_quota')->default(true);
            $table->boolean('is_paid')->default(true);
            $table->bigInteger('max_days')->nullable();
            $table->timestamps();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->foreignId('leave_type_id')->nullable()->index();
            $table->date('starts_at');
            $table->date('ends_at');
            $table->bigInteger('days')->default(1);
            $table->text('reason')->nullable();
            $table->string('status')->default('menunggu');
            $table->foreignId('approved_by')->nullable()->index();
            $table->dateTime('approved_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('date');
            $table->decimal('hours', 20, 4);
            $table->boolean('is_holiday')->default(false);
            $table->decimal('amount', 20, 2)->default(0);
            $table->text('reason')->nullable();
            $table->string('status')->default('menunggu');
            $table->foreignId('approved_by')->nullable()->index();
            $table->dateTime('approved_at')->nullable();
            $table->bigInteger('payslip_id')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('date');
            $table->text('description')->nullable();
            $table->decimal('total', 20, 2)->default(0);
            $table->string('status')->default('menunggu');
            $table->foreignId('approved_by')->nullable()->index();
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('journal_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->string('receipt')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_claim_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->index();
            $table->string('description');
            $table->decimal('amount', 20, 2);
            $table->timestamps();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('date');
            $table->decimal('amount', 20, 2);
            $table->decimal('installment', 20, 2);
            $table->decimal('paid', 20, 2)->default(0);
            $table->string('status')->default('draft');
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('journal_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payroll_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('kind')->default('tunjangan');
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('percent', 9, 4)->default(0);
            $table->boolean('taxable')->default(true);
            $table->boolean('for_all')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('account_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('employee_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('payroll_component_id')->nullable()->index();
            $table->decimal('amount', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('period');
            $table->string('kind')->default('bulanan');
            $table->date('date');
            $table->string('status')->default('draft');
            $table->decimal('gross', 20, 2)->default(0);
            $table->decimal('deductions', 20, 2)->default(0);
            $table->decimal('employer_cost', 20, 2)->default(0);
            $table->decimal('net', 20, 2)->default(0);
            $table->bigInteger('employees_count')->default(0);
            $table->foreignId('journal_id')->nullable()->index();
            $table->foreignId('payment_journal_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->decimal('gross', 20, 2)->default(0);
            $table->decimal('taxable', 20, 2)->default(0);
            $table->decimal('pph21', 20, 2)->default(0);
            $table->string('ter_category')->nullable();
            $table->decimal('ter_rate', 9, 4)->default(0);
            $table->decimal('bpjs_employee', 20, 2)->default(0);
            $table->decimal('bpjs_employer', 20, 2)->default(0);
            $table->decimal('loan_deduction', 20, 2)->default(0);
            $table->decimal('absence_deduction', 20, 2)->default(0);
            $table->decimal('overtime', 20, 2)->default(0);
            $table->decimal('deductions', 20, 2)->default(0);
            $table->decimal('net', 20, 2)->default(0);
            $table->bigInteger('days_worked')->default(0);
            $table->json('details')->nullable();
            $table->timestamps();
        });

        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('title');
            $table->foreignId('department_id')->nullable()->index();
            $table->string('slug')->nullable()->index();
            $table->bigInteger('quota')->default(1);
            $table->string('location')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('dibuka');
            $table->date('closes_at')->nullable();
            $table->timestamps();
        });

        Schema::create('applicants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('job_opening_id')->nullable()->index();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('stage')->default('baru');
            $table->bigInteger('rating')->default(0);
            $table->string('resume')->nullable();
            $table->text('cover')->nullable();
            $table->dateTime('interview_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('appraisals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->foreignId('reviewer_id')->nullable()->index();
            $table->string('period');
            $table->json('items')->nullable();
            $table->decimal('score', 20, 4)->default(0);
            $table->string('status')->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('trainer')->nullable();
            $table->date('date');
            $table->date('ends_at')->nullable();
            $table->string('location')->nullable();
            $table->decimal('cost', 20, 2)->default(0);
            $table->text('material')->nullable();
            $table->string('status')->default('direncanakan');
            $table->timestamps();
        });

        Schema::create('training_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained('trainings')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->bigInteger('score')->nullable();
            $table->boolean('passed')->default(false);
            $table->string('certificate_no')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('title');
            $table->text('body')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('training_participants');
        Schema::dropIfExists('trainings');
        Schema::dropIfExists('appraisals');
        Schema::dropIfExists('applicants');
        Schema::dropIfExists('job_openings');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('employee_components');
        Schema::dropIfExists('payroll_components');
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('expense_claim_lines');
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('positions');
        Schema::dropIfExists('departments');
    }
};
