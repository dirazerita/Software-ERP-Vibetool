<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $own = function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
        };

        Schema::create('bank_connections', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('account_id')->nullable()->index();
            $table->string('bank');
            $table->string('environment')->default('uji');
            $table->string('client_id')->nullable();
            $table->text('client_secret')->nullable();
            $table->text('private_key')->nullable();
            $table->string('partner_id')->nullable();
            $table->string('channel_id')->nullable();
            $table->string('source_number')->nullable();
            $table->string('base_url')->nullable();
            $table->json('options')->nullable();
            $table->decimal('balance', 20, 2)->nullable();
            $table->dateTime('balance_at')->nullable();
            $table->dateTime('synced_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_batches', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('bank_connection_id')->nullable()->index();
            $table->string('status')->index()->default('draft');
            $table->decimal('total', 20, 2)->default(0);
            $table->bigInteger('count')->default(0);
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('approved_by')->nullable()->index();
            $table->dateTime('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_batch_id')->constrained('payment_batches')->cascadeOnDelete();
            $table->string('kind')->default('faktur');
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('payslip_id')->nullable()->index();
            $table->foreignId('expense_claim_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('account_id')->nullable()->index();
            $table->string('name');
            $table->string('bank_code')->nullable();
            $table->string('bank_number')->nullable();
            $table->string('bank_holder')->nullable();
            $table->string('checked_name')->nullable();
            $table->decimal('amount', 20, 2);
            $table->string('remark')->nullable();
            $table->string('method')->nullable();
            $table->string('status')->index()->default('siap');
            $table->string('reference')->nullable();
            $table->string('external_id')->nullable();
            $table->string('bank_reference')->nullable();
            $table->text('message')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->foreignId('payment_id')->nullable()->index();
            $table->boolean('is_posted')->default(false);
            $table->timestamps();
        });

        Schema::create('accounting_books', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('code');
            $table->string('name');
            $table->string('standard');
            $table->json('asset_rules')->nullable();
            $table->json('ecl')->nullable();
            $table->boolean('use_leases')->default(false);
            $table->string('synced_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('book_entries', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->foreignId('accounting_book_id')->nullable()->index();
            $table->date('date')->index();
            $table->string('kind')->default('manual');
            $table->string('description')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('book_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_entry_id')->constrained('book_entries')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->index();
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('leases', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('name');
            $table->foreignId('partner_id')->nullable()->index();
            $table->date('starts_at');
            $table->bigInteger('months');
            $table->decimal('payment', 20, 2);
            $table->decimal('rate', 9, 4)->default(10);
            $table->decimal('initial_cost', 20, 2)->default(0);
            $table->foreignId('expense_account_id')->nullable()->index();
            $table->string('status')->index()->default('aktif');
            $table->date('ended_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('revenue_contracts', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('document_id')->nullable()->index();
            $table->string('name');
            $table->date('date');
            $table->decimal('price', 20, 2);
            $table->decimal('variable_price', 20, 2)->default(0);
            $table->decimal('billed', 20, 2)->default(0);
            $table->decimal('recognized', 20, 2)->default(0);
            $table->decimal('asset', 20, 2)->default(0);
            $table->decimal('liability', 20, 2)->default(0);
            $table->string('status')->index()->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('revenue_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('revenue_contract_id')->constrained('revenue_contracts')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('standalone_price', 20, 2)->default(0);
            $table->decimal('allocated', 20, 2)->default(0);
            $table->string('method')->default('sekaligus');
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->decimal('progress', 9, 4)->default(0);
            $table->decimal('recognized', 20, 2)->default(0);
            $table->date('satisfied_at')->nullable();
            $table->foreignId('account_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('revenue_recognitions', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('revenue_obligation_id')->nullable()->index();
            $table->string('period')->index();
            $table->date('date');
            $table->decimal('amount', 20, 2);
            $table->string('reason')->nullable();
            $table->foreignId('journal_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('customs_documents', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('direction')->index()->default('masuk');
            $table->string('doc_type');
            $table->string('aju_number')->nullable();
            $table->string('registration_number')->index();
            $table->date('registration_date')->index();
            $table->string('office')->nullable();
            $table->string('proof_number')->nullable();
            $table->date('proof_date')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('document_id')->nullable()->index();
            $table->string('currency')->default('IDR');
            $table->decimal('rate', 20, 6)->default(1);
            $table->string('status')->index()->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('customs_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customs_document_id')->constrained('customs_documents')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4);
            $table->decimal('value', 20, 2)->default(0);
            $table->string('hs_code')->nullable();
            $table->timestamps();
        });

        Schema::create('access_logs', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('user_id')->nullable()->index();
            $table->string('page');
            $table->string('ip')->nullable();
            $table->dateTime('at')->index();
            $table->timestamps();
        });

        Schema::table('partners', function (Blueprint $table) {
            $table->string('bank_code')->nullable();
            $table->string('bank_number')->nullable();
            $table->string('bank_holder')->nullable();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->string('bank_code')->nullable();
        });
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('tax_rule')->nullable();
        });
        Schema::table('assets', function (Blueprint $table) {
            $table->string('tax_group')->nullable();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->string('hs_code')->nullable();
            $table->string('customs_category')->nullable();
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('revenue_contract_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['revenue_contract_id']);
            $table->dropColumn('revenue_contract_id');
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['hs_code', 'customs_category']));
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('tax_group'));
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('tax_rule'));
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('bank_code'));
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn(['bank_code', 'bank_number', 'bank_holder']));
        Schema::dropIfExists('access_logs');
        Schema::dropIfExists('customs_lines');
        Schema::dropIfExists('customs_documents');
        Schema::dropIfExists('revenue_recognitions');
        Schema::dropIfExists('revenue_obligations');
        Schema::dropIfExists('revenue_contracts');
        Schema::dropIfExists('leases');
        Schema::dropIfExists('book_entry_lines');
        Schema::dropIfExists('book_entries');
        Schema::dropIfExists('accounting_books');
        Schema::dropIfExists('payment_batch_items');
        Schema::dropIfExists('payment_batches');
        Schema::dropIfExists('bank_connections');
    }
};
