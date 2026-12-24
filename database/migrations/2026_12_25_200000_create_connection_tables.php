<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $own = fn (Blueprint $t) => $t->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();

        Schema::create('user_identities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('provider', 50);
            $t->string('subject', 190);
            $t->timestamps();
            $t->unique(['provider', 'subject']);
        });

        Schema::create('marketplace_shops', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->string('platform', 30);
            $t->string('external_id', 100);
            $t->string('name');
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->dateTime('expires_at')->nullable();
            $t->dateTime('refresh_expires_at')->nullable();
            $t->string('cipher')->nullable();
            $t->foreignId('warehouse_id')->nullable()->index();
            $t->boolean('pull_orders')->default(true);
            $t->boolean('post_orders')->default(true);
            $t->boolean('push_stock')->default(false);
            $t->string('status')->default('aktif');
            $t->dateTime('orders_synced_at')->nullable();
            $t->dateTime('stock_synced_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
            $t->unique(['platform', 'external_id']);
        });
        Schema::create('marketplace_items', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('marketplace_shop_id')->constrained('marketplace_shops')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->index();
            $t->string('item_id', 60);
            $t->string('variant_id', 60)->default('0');
            $t->string('external_warehouse', 60)->nullable();
            $t->string('sku')->nullable()->index();
            $t->string('name')->nullable();
            $t->bigInteger('sent_stock')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->string('error')->nullable();
            $t->timestamps();
            $t->unique(['marketplace_shop_id', 'item_id', 'variant_id']);
        });

        Schema::create('bank_links', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->foreignId('account_id')->nullable()->index();
            $t->string('provider', 30)->default('moota');
            $t->string('external_id', 100);
            $t->string('label')->nullable();
            $t->dateTime('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'provider', 'external_id']);
        });

        Schema::create('tax_slips', function (Blueprint $t) use ($own) {
            $t->id();
            $own($t);
            $t->string('kind', 30)->default('unifikasi');
            $t->date('date');
            $t->foreignId('partner_id')->nullable()->index();
            $t->foreignId('payment_id')->nullable()->index();
            $t->string('object_code', 20)->nullable();
            $t->decimal('base', 20, 2)->default(0);
            $t->decimal('deemed', 9, 4)->default(100);
            $t->decimal('rate', 9, 4)->default(0);
            $t->decimal('amount', 20, 2)->default(0);
            $t->string('ptkp', 10)->nullable();
            $t->string('document_kind', 40)->default('CommercialInvoice');
            $t->string('document_number')->nullable();
            $t->date('document_date')->nullable();
            $t->string('slip_number')->nullable()->index();
            $t->string('status', 30)->default('belum');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::table('payments', fn (Blueprint $t) => $t->string('tax_object_code', 20)->nullable());

        Schema::table('sign_requests', function (Blueprint $t) {
            $t->string('method')->default('biasa');
            $t->string('phone')->nullable();
            $t->string('external_id')->nullable()->index();
            $t->string('external_status')->nullable();
            $t->string('file')->nullable();
        });
        Schema::table('documents', function (Blueprint $t) {
            $t->string('client_ref', 80)->nullable();
            $t->string('tax_external_id')->nullable();
            $t->string('tax_status')->nullable();
            $t->unique(['company_id', 'client_ref']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->dropUnique(['company_id', 'client_ref']);
            $t->dropColumn(['client_ref', 'tax_external_id', 'tax_status']);
        });
        Schema::table('sign_requests', fn (Blueprint $t) => $t->dropColumn(['method', 'phone', 'external_id', 'external_status', 'file']));
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('tax_object_code'));
        foreach (['tax_slips', 'bank_links', 'marketplace_items', 'marketplace_shops', 'user_identities'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
