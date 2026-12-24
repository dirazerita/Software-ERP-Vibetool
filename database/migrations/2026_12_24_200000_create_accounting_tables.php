<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code')->index();
            $table->string('name');
            $table->string('type');
            $table->string('subtype');
            $table->foreignId('parent_id')->nullable()->index();
            $table->boolean('is_group')->default(false);
            $table->string('currency')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_number')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('symbol')->nullable();
            $table->timestamps();
        });

        Schema::create('currency_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('currency');
            $table->date('date');
            $table->decimal('rate', 20, 6);
            $table->timestamps();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('kind')->default('ppn');
            $table->decimal('rate', 9, 4)->default(0);
            $table->double('dpp_factor')->default(1);
            $table->foreignId('sales_account_id')->nullable()->index();
            $table->foreignId('purchase_account_id')->nullable()->index();
            $table->string('trx_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->date('date')->index();
            $table->string('type')->default('umum');
            $table->text('description')->nullable();
            $table->nullableMorphs('source', 'journals_source_ix');
            $table->string('status')->default('posted');
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('reversal_of')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journals')->cascadeOnDelete();
            $table->date('date')->index();
            $table->foreignId('account_id')->nullable()->index();
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('cost_center_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->string('description')->nullable();
            $table->string('currency')->nullable();
            $table->decimal('fc_amount', 20, 2)->nullable();
            $table->bigInteger('bank_statement_id')->nullable();
            $table->timestamps();
        });

        Schema::create('period_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->date('date_from');
            $table->date('date_to');
            $table->foreignId('journal_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->string('type');
            $table->date('date');
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->foreignId('account_id')->nullable()->index();
            $table->string('method')->default('transfer');
            $table->string('currency')->default('IDR');
            $table->decimal('rate', 20, 6)->default(1);
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('withholding', 20, 2)->default(0);
            $table->foreignId('withholding_account_id')->nullable()->index();
            $table->decimal('charge', 20, 2)->default(0);
            $table->string('reference')->nullable();
            $table->string('status')->default('draft');
            $table->string('giro_number')->nullable();
            $table->date('giro_due')->nullable();
            $table->string('giro_status')->nullable();
            $table->foreignId('journal_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->string('gateway_ref')->nullable();
            $table->json('custom')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->index();
            $table->decimal('amount', 20, 2);
            $table->timestamps();
        });

        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->string('type');
            $table->date('date');
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('to_account_id')->nullable()->index();
            $table->decimal('amount', 20, 2)->default(0);
            $table->text('description')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('status')->default('draft');
            $table->foreignId('journal_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('cash_transaction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_transaction_id')->constrained('cash_transactions')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->index();
            $table->decimal('amount', 20, 2);
            $table->string('description')->nullable();
            $table->foreignId('cost_center_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->index();
            $table->date('date');
            $table->text('description')->nullable();
            $table->string('reference')->nullable();
            $table->decimal('amount', 20, 2);
            $table->decimal('balance', 20, 2)->nullable();
            $table->string('status')->default('belum');
            $table->foreignId('journal_line_id')->nullable()->index();
            $table->string('hash')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->bigInteger('year');
            $table->string('name');
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('cost_center_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->json('months')->nullable();
            $table->decimal('total', 20, 2)->default(0);
            $table->boolean('block_over')->default(false);
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('category')->nullable();
            $table->date('acquired_at');
            $table->decimal('cost', 20, 2);
            $table->decimal('salvage', 20, 2)->default(0);
            $table->bigInteger('life_months')->default(48);
            $table->string('method')->default('garis_lurus');
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('accum_account_id')->nullable()->index();
            $table->foreignId('expense_account_id')->nullable()->index();
            $table->decimal('accumulated', 20, 2)->default(0);
            $table->string('location')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->date('insured_until')->nullable();
            $table->string('status')->default('aktif');
            $table->date('disposed_at')->nullable();
            $table->decimal('disposal_value', 20, 2)->nullable();
            $table->text('notes')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('period');
            $table->date('date');
            $table->decimal('amount', 20, 2);
            $table->foreignId('journal_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('recurrings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('kind');
            $table->bigInteger('source_id')->nullable();
            $table->bigInteger('interval_months')->default(1);
            $table->date('next_date');
            $table->date('end_date')->nullable();
            $table->boolean('auto_post')->default(true);
            $table->boolean('is_active')->default(true);
            $table->bigInteger('run_count')->default(0);
            $table->timestamps();
        });

        Schema::create('amortizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('total', 20, 2);
            $table->bigInteger('months');
            $table->date('start_date');
            $table->foreignId('balance_account_id')->nullable()->index();
            $table->foreignId('expense_account_id')->nullable()->index();
            $table->bigInteger('posted_months')->default(0);
            $table->string('status')->default('aktif');
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('amortizations');
        Schema::dropIfExists('recurrings');
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('cash_transaction_lines');
        Schema::dropIfExists('cash_transactions');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('period_closings');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('currency_rates');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('accounts');
    }
};
