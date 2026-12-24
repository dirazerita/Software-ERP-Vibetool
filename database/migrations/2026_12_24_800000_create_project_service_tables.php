<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code')->index();
            $table->string('name');
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('manager_id')->nullable()->index();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->decimal('contract_value', 20, 2)->default(0);
            $table->decimal('budget', 20, 2)->default(0);
            $table->decimal('retention_pct', 9, 4)->default(0);
            $table->decimal('progress', 9, 4)->default(0);
            $table->string('status')->default('berjalan');
            $table->text('description')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('project_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('group')->nullable();
            $table->string('description');
            $table->string('kind')->default('material');
            $table->decimal('qty', 20, 4)->default(1);
            $table->string('unit')->nullable();
            $table->decimal('price', 20, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('percent', 9, 4)->default(0);
            $table->decimal('amount', 20, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->decimal('progress_required', 9, 4)->default(0);
            $table->foreignId('document_id')->nullable()->index();
            $table->string('status')->default('belum');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->index();
            $table->foreignId('parent_id')->nullable()->index();
            $table->foreignId('depends_on')->nullable()->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('rencana');
            $table->string('priority')->default('sedang');
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('starts_at')->nullable();
            $table->date('due_date')->nullable();
            $table->bigInteger('progress')->default(0);
            $table->decimal('estimate_hours', 20, 4)->default(0);
            $table->decimal('weight', 9, 4)->default(1);
            $table->bigInteger('position')->default(0);
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->foreignId('task_id')->nullable()->index();
            $table->date('date');
            $table->decimal('hours', 20, 4);
            $table->text('description')->nullable();
            $table->boolean('billable')->default(true);
            $table->decimal('rate', 20, 2)->default(0);
            $table->decimal('cost', 20, 2)->default(0);
            $table->foreignId('document_id')->nullable()->index();
            $table->string('status')->default('menunggu');
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->string('subject');
            $table->text('description')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('contact_name')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('channel')->default('web');
            $table->string('category')->nullable();
            $table->string('priority')->default('sedang');
            $table->string('status')->default('baru');
            $table->foreignId('employee_id')->nullable()->index();
            $table->dateTime('sla_due_at')->nullable();
            $table->dateTime('first_response_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->bigInteger('rating')->nullable();
            $table->string('token')->nullable()->index();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('kb_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->nullable()->index();
            $table->string('category')->nullable();
            $table->text('body')->nullable();
            $table->boolean('is_public')->default(true);
            $table->bigInteger('views')->default(0);
            $table->timestamps();
        });

        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('ticket_id')->nullable()->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('address')->nullable();
            $table->string('serial_number')->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->string('status')->default('dijadwalkan');
            $table->json('checklist')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->decimal('fee', 20, 2)->default(0);
            $table->foreignId('document_id')->nullable()->index();
            $table->text('result')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('service_order_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained('service_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4)->default(1);
            $table->decimal('price', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('plate');
            $table->string('name');
            $table->string('kind')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->bigInteger('year')->nullable();
            $table->bigInteger('odometer')->default(0);
            $table->date('tax_due')->nullable();
            $table->date('kir_due')->nullable();
            $table->date('insurance_due')->nullable();
            $table->foreignId('asset_id')->nullable()->index();
            $table->string('status')->default('aktif');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicle_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->index();
            $table->string('kind')->default('bbm');
            $table->date('date');
            $table->bigInteger('odometer')->nullable();
            $table->decimal('liters', 20, 4)->nullable();
            $table->decimal('cost', 20, 2)->default(0);
            $table->string('description')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->date('starts_at');
            $table->date('ends_at');
            $table->date('returned_at')->nullable();
            $table->decimal('deposit', 20, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
            $table->decimal('penalty', 20, 2)->default(0);
            $table->decimal('penalty_per_day', 20, 2)->default(0);
            $table->string('status')->default('draft');
            $table->foreignId('document_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained('rentals')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('asset_id')->nullable()->index();
            $table->string('description')->nullable();
            $table->decimal('qty', 20, 4)->default(1);
            $table->decimal('rate', 20, 2)->default(0);
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('rental_lines');
        Schema::dropIfExists('rentals');
        Schema::dropIfExists('vehicle_logs');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('service_order_parts');
        Schema::dropIfExists('service_orders');
        Schema::dropIfExists('kb_articles');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('timesheets');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('project_budgets');
        Schema::dropIfExists('projects');
    }
};
