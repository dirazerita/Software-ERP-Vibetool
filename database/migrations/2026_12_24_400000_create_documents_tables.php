<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('type')->index();
            $table->string('number')->index();
            $table->date('date')->index();
            $table->date('due_date')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->string('currency')->default('IDR');
            $table->decimal('rate', 20, 6)->default(1);
            $table->string('status')->default('draft')->index();
            $table->decimal('subtotal', 20, 2)->default(0);
            $table->decimal('discount_amount', 20, 2)->default(0);
            $table->decimal('discount_total', 20, 2)->default(0);
            $table->decimal('dpp', 20, 2)->default(0);
            $table->decimal('tax_total', 20, 2)->default(0);
            $table->decimal('shipping', 20, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
            $table->decimal('paid', 20, 2)->default(0);
            $table->decimal('dp_applied', 20, 2)->default(0);
            $table->boolean('is_dp')->default(false);
            $table->boolean('update_stock')->default(false);
            $table->boolean('tax_inclusive')->default(false);
            $table->foreignId('source_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->foreignId('cost_center_id')->nullable()->index();
            $table->foreignId('salesperson_id')->nullable()->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->foreignId('pos_session_id')->nullable()->index();
            $table->string('reference')->nullable();
            $table->string('tax_number')->nullable();
            $table->text('ship_address')->nullable();
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            $table->string('channel')->nullable();
            $table->string('promo_code')->nullable();
            $table->foreignId('journal_id')->nullable()->index();
            $table->dateTime('posted_at')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('token')->nullable()->index();
            $table->json('meta')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained('documents')->cascadeOnDelete();
            $table->bigInteger('position')->default(0);
            $table->foreignId('product_id')->nullable()->index();
            $table->text('description')->nullable();
            $table->decimal('qty', 20, 4)->default(1);
            $table->foreignId('unit_id')->nullable()->index();
            $table->decimal('factor', 20, 4)->default(1);
            $table->decimal('price', 20, 2)->default(0);
            $table->decimal('discount', 9, 4)->default(0);
            $table->foreignId('tax_id')->nullable()->index();
            $table->decimal('tax_amount', 20, 2)->default(0);
            $table->decimal('subtotal', 20, 2)->default(0);
            $table->decimal('total', 20, 2)->default(0);
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('cost_center_id')->nullable()->index();
            $table->foreignId('project_id')->nullable()->index();
            $table->foreignId('source_line_id')->nullable()->index();
            $table->decimal('qty_done', 20, 4)->default(0);
            $table->decimal('qty_billed', 20, 4)->default(0);
            $table->string('lot_number')->nullable();
            $table->date('expired_at')->nullable();
            $table->foreignId('location_id')->nullable()->index();
            $table->decimal('cost', 20, 6)->default(0);
            $table->decimal('cost_total', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('billing_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('partner_id')->nullable()->index();
            $table->date('collect_date')->nullable();
            $table->string('status')->default('draft');
            $table->decimal('total', 20, 2)->default(0);
            $table->text('notes')->nullable();
            $table->json('document_ids')->nullable();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('billing_receipts');
        Schema::dropIfExists('document_lines');
        Schema::dropIfExists('documents');
    }
};
