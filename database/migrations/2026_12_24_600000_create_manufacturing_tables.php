<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_centers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->decimal('hours_per_day', 20, 4)->default(8);
            $table->decimal('cost_per_hour', 20, 2)->default(0);
            $table->decimal('overhead_per_hour', 20, 2)->default(0);
            $table->decimal('efficiency', 9, 4)->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('boms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->string('code');
            $table->bigInteger('version')->default(1);
            $table->decimal('qty', 20, 4)->default(1);
            $table->string('kind')->default('produksi');
            $table->foreignId('vendor_id')->nullable()->index();
            $table->decimal('subcontract_cost', 20, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('bom_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_id')->constrained('boms')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4);
            $table->decimal('scrap_pct', 9, 4)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('bom_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_id')->constrained('boms')->cascadeOnDelete();
            $table->foreignId('work_center_id')->nullable()->index();
            $table->string('name');
            $table->bigInteger('sequence')->default(1);
            $table->decimal('setup_minutes', 20, 4)->default(0);
            $table->decimal('minutes', 20, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('bom_outputs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bom_id')->constrained('boms')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4);
            $table->decimal('cost_share', 9, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('bom_id')->nullable()->index();
            $table->decimal('qty', 20, 4);
            $table->decimal('qty_produced', 20, 4)->default(0);
            $table->decimal('qty_scrap', 20, 4)->default(0);
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->foreignId('output_warehouse_id')->nullable()->index();
            $table->date('planned_start')->nullable();
            $table->date('planned_end')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('status')->default('draft');
            $table->string('kind')->default('produksi');
            $table->foreignId('vendor_id')->nullable()->index();
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('parent_id')->nullable()->index();
            $table->bigInteger('priority')->default(3);
            $table->string('lot_number')->nullable();
            $table->decimal('material_cost', 20, 2)->default(0);
            $table->decimal('labor_cost', 20, 2)->default(0);
            $table->decimal('overhead_cost', 20, 2)->default(0);
            $table->decimal('subcontract_cost', 20, 2)->default(0);
            $table->decimal('unit_cost', 20, 6)->default(0);
            $table->foreignId('journal_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('production_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained('production_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty_required', 20, 4);
            $table->decimal('qty_consumed', 20, 4)->default(0);
            $table->decimal('cost', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('production_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained('production_orders')->cascadeOnDelete();
            $table->foreignId('work_center_id')->nullable()->index();
            $table->string('name');
            $table->bigInteger('sequence')->default(1);
            $table->decimal('planned_minutes', 20, 4)->default(0);
            $table->decimal('actual_minutes', 20, 4)->default(0);
            $table->string('status')->default('antre');
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('scheduled_date')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->decimal('qty_good', 20, 4)->default(0);
            $table->decimal('qty_reject', 20, 4)->default(0);
            $table->decimal('downtime_minutes', 20, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('mrp_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->string('kind');
            $table->decimal('qty', 20, 4);
            $table->date('need_date')->nullable();
            $table->date('order_date')->nullable();
            $table->text('reason')->nullable();
            $table->string('status')->default('usulan');
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        Schema::create('quality_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('product_id')->nullable()->index();
            $table->string('stage')->default('masuk');
            $table->json('parameters')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('quality_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('quality_plan_id')->nullable()->index();
            $table->string('stage')->default('masuk');
            $table->foreignId('product_id')->nullable()->index();
            $table->nullableMorphs('source', 'quality_checks_source_ix');
            $table->string('lot_number')->nullable();
            $table->decimal('qty', 20, 4)->default(0);
            $table->decimal('qty_pass', 20, 4)->default(0);
            $table->decimal('qty_fail', 20, 4)->default(0);
            $table->json('results')->nullable();
            $table->string('status')->default('menunggu');
            $table->string('disposition')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->dateTime('checked_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('machines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->foreignId('work_center_id')->nullable()->index();
            $table->foreignId('asset_id')->nullable()->index();
            $table->bigInteger('interval_days')->default(90);
            $table->date('last_service_at')->nullable();
            $table->date('next_service_at')->nullable();
            $table->string('status')->default('aktif');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('maintenance_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('machine_id')->nullable()->index();
            $table->foreignId('vehicle_id')->nullable()->index();
            $table->string('kind')->default('preventif');
            $table->date('date');
            $table->string('status')->default('dijadwalkan');
            $table->text('description')->nullable();
            $table->foreignId('employee_id')->nullable()->index();
            $table->decimal('cost', 20, 2)->default(0);
            $table->bigInteger('downtime_minutes')->default(0);
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('engineering_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->foreignId('bom_id')->nullable()->index();
            $table->string('title');
            $table->text('reason')->nullable();
            $table->json('changes')->nullable();
            $table->string('status')->default('draft');
            $table->foreignId('new_bom_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('engineering_changes');
        Schema::dropIfExists('maintenance_orders');
        Schema::dropIfExists('machines');
        Schema::dropIfExists('quality_checks');
        Schema::dropIfExists('quality_plans');
        Schema::dropIfExists('mrp_suggestions');
        Schema::dropIfExists('production_operations');
        Schema::dropIfExists('production_materials');
        Schema::dropIfExists('production_orders');
        Schema::dropIfExists('bom_outputs');
        Schema::dropIfExists('bom_operations');
        Schema::dropIfExists('bom_lines');
        Schema::dropIfExists('boms');
        Schema::dropIfExists('work_centers');
    }
};
