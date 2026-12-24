<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('position')->default(0);
            $table->bigInteger('probability')->default(0);
            $table->string('kind')->default('terbuka');
            $table->string('color')->nullable();
            $table->timestamps();
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('company_name')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('source')->nullable();
            $table->foreignId('lead_stage_id')->nullable()->index();
            $table->decimal('expected_revenue', 20, 2)->default(0);
            $table->bigInteger('probability')->default(10);
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->dateTime('next_action_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('lost_reason')->nullable();
            $table->bigInteger('position')->default(0);
            $table->text('notes')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->nullableMorphs('subject', 'activities_subject_ix');
            $table->string('kind')->default('tugas');
            $table->string('title');
            $table->dateTime('due_at')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->text('result')->nullable();
            $table->double('lat')->nullable();
            $table->double('lng')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->string('period');
            $table->decimal('target', 20, 2);
            $table->decimal('commission_pct', 9, 4)->default(0);
            $table->decimal('bonus', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('partner_id')->nullable()->index();
            $table->bigInteger('interval_months')->default(1);
            $table->date('next_date');
            $table->date('end_date')->nullable();
            $table->string('status')->default('aktif');
            $table->boolean('auto_post')->default(true);
            $table->bigInteger('run_count')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->string('description')->nullable();
            $table->decimal('qty', 20, 4)->default(1);
            $table->decimal('price', 20, 2)->default(0);
            $table->foreignId('tax_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->string('title');
            $table->string('kind')->default('penjualan');
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->decimal('value', 20, 2)->default(0);
            $table->bigInteger('notice_days')->default(30);
            $table->string('status')->default('draft');
            $table->text('terms')->nullable();
            $table->string('file')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('pos_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->foreignId('cash_account_id')->nullable()->index();
            $table->foreignId('bank_account_id')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pos_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('pos_register_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->decimal('opening_cash', 20, 2)->default(0);
            $table->decimal('expected_cash', 20, 2)->default(0);
            $table->decimal('closing_cash', 20, 2)->nullable();
            $table->string('status')->default('buka');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('loyalty_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('document_id')->nullable()->index();
            $table->bigInteger('points');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('channel')->default('email');
            $table->string('segment')->default('semua');
            $table->string('segment_group')->nullable();
            $table->string('subject')->nullable();
            $table->text('message')->nullable();
            $table->string('status')->default('draft');
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->bigInteger('recipients')->default(0);
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('loyalty_entries');
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('pos_registers');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('subscription_lines');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('sales_targets');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('lead_stages');
    }
};
