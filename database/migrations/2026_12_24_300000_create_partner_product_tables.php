<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code')->index();
            $table->string('name')->index();
            $table->string('kind')->default('perusahaan');
            $table->boolean('is_customer')->default(true);
            $table->boolean('is_vendor')->default(false);
            $table->string('group')->nullable();
            $table->string('npwp')->nullable();
            $table->string('nik')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('whatsapp')->nullable();
            $table->string('contact_person')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->bigInteger('term_days')->default(0);
            $table->decimal('credit_limit', 20, 2)->default(0);
            $table->foreignId('price_list_id')->nullable()->index();
            $table->foreignId('salesperson_id')->nullable()->index();
            $table->string('currency')->default('IDR');
            $table->bigInteger('points')->default(0);
            $table->string('portal_token')->nullable()->index();
            $table->boolean('is_blocked')->default(false);
            $table->string('block_reason')->nullable();
            $table->text('notes')->nullable();
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('coretax_code')->nullable();
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->index();
            $table->foreignId('inventory_account_id')->nullable()->index();
            $table->foreignId('cogs_account_id')->nullable()->index();
            $table->foreignId('income_account_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('sku')->index();
            $table->string('barcode')->nullable()->index();
            $table->string('name')->index();
            $table->string('type')->default('stok');
            $table->foreignId('category_id')->nullable()->index();
            $table->foreignId('unit_id')->nullable()->index();
            $table->decimal('sale_price', 20, 2)->default(0);
            $table->decimal('min_price', 20, 2)->default(0);
            $table->decimal('cost', 20, 6)->default(0);
            $table->string('tracking')->default('tidak');
            $table->string('valuation')->default('rata');
            $table->foreignId('tax_id')->nullable()->index();
            $table->foreignId('purchase_tax_id')->nullable()->index();
            $table->foreignId('vendor_id')->nullable()->index();
            $table->decimal('min_stock', 20, 4)->default(0);
            $table->decimal('reorder_qty', 20, 4)->default(0);
            $table->bigInteger('lead_days')->default(0);
            $table->foreignId('parent_id')->nullable()->index();
            $table->json('attributes')->nullable();
            $table->boolean('is_sold')->default(true);
            $table->boolean('is_purchased')->default(true);
            $table->boolean('is_manufactured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('shop_visible')->default(false);
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->decimal('weight', 20, 4)->nullable();
            $table->bigInteger('warranty_months')->default(0);
            $table->boolean('qc_required')->default(false);
            $table->decimal('qty_on_hand', 20, 4)->default(0);
            $table->decimal('stock_value', 20, 2)->default(0);
            $table->json('custom')->nullable();
            $table->timestamps();
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->index();
            $table->decimal('factor', 20, 4)->default(1);
            $table->string('barcode')->nullable();
            $table->decimal('price', 20, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('product_kits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('component_id')->nullable()->index();
            $table->decimal('qty', 20, 4)->default(1);
            $table->timestamps();
        });

        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('currency')->default('IDR');
            $table->decimal('percent', 9, 4)->default(0);
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('min_qty', 20, 4)->default(1);
            $table->decimal('price', 20, 2)->nullable();
            $table->decimal('discount', 9, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('kind');
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('category_id')->nullable()->index();
            $table->decimal('min_qty', 20, 4)->default(0);
            $table->decimal('min_amount', 20, 2)->default(0);
            $table->decimal('value', 20, 2)->default(0);
            $table->foreignId('free_product_id')->nullable()->index();
            $table->decimal('free_qty', 20, 4)->default(0);
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->string('channel')->default('semua');
            $table->boolean('is_active')->default(true);
            $table->bigInteger('used_count')->default(0);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->foreignId('branch_id')->nullable()->index();
            $table->string('kind')->default('normal');
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->string('code');
            $table->string('name')->nullable();
            $table->string('zone')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->string('number')->index();
            $table->string('kind')->default('lot');
            $table->date('made_at')->nullable();
            $table->date('expired_at')->nullable();
            $table->date('warranty_until')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->bigInteger('product_id')->index();
            $table->bigInteger('warehouse_id')->index();
            $table->bigInteger('location_id')->default(0);
            $table->bigInteger('lot_id')->default(0);
            $table->decimal('qty', 20, 4)->default(0);
            $table->unique(['product_id', 'warehouse_id', 'location_id', 'lot_id'], 'stock_balances_uq');
            $table->timestamps();
        });

        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->date('date')->index();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->foreignId('location_id')->nullable()->index();
            $table->foreignId('lot_id')->nullable()->index();
            $table->decimal('qty', 20, 4);
            $table->decimal('unit_cost', 20, 6)->default(0);
            $table->decimal('value', 20, 2)->default(0);
            $table->decimal('remaining_qty', 20, 4)->default(0);
            $table->decimal('remaining_value', 20, 2)->default(0);
            $table->nullableMorphs('source', 'stock_moves_source_ix');
            $table->string('kind')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->string('type');
            $table->date('date');
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->foreignId('to_warehouse_id')->nullable()->index();
            $table->foreignId('account_id')->nullable()->index();
            $table->string('status')->default('draft');
            $table->string('reason')->nullable();
            $table->foreignId('journal_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_entry_id')->constrained('stock_entries')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->string('lot_number')->nullable();
            $table->date('expired_at')->nullable();
            $table->foreignId('location_id')->nullable()->index();
            $table->foreignId('to_location_id')->nullable()->index();
            $table->decimal('system_qty', 20, 4)->default(0);
            $table->decimal('qty', 20, 4)->default(0);
            $table->decimal('unit_cost', 20, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('pickings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->string('kind');
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->string('status')->default('draft');
            $table->foreignId('assignee_id')->nullable()->index();
            $table->string('courier')->nullable();
            $table->string('tracking_no')->nullable();
            $table->bigInteger('packages')->default(1);
            $table->decimal('weight', 20, 4)->nullable();
            $table->dateTime('done_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('picking_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('picking_id')->constrained('pickings')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('location_id')->nullable()->index();
            $table->string('lot_number')->nullable();
            $table->decimal('qty', 20, 4);
            $table->decimal('done_qty', 20, 4)->default(0);
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('picking_lines');
        Schema::dropIfExists('pickings');
        Schema::dropIfExists('stock_entry_lines');
        Schema::dropIfExists('stock_entries');
        Schema::dropIfExists('stock_moves');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('lots');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
        Schema::dropIfExists('product_kits');
        Schema::dropIfExists('product_units');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('units');
        Schema::dropIfExists('partners');
    }
};
