<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfq_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('token')->unique();
            $table->string('status')->default('diundang');
            $table->bigInteger('lead_days')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->decimal('total', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('rfq_bid_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_bid_id')->constrained('rfq_bids')->cascadeOnDelete();
            $table->foreignId('document_line_id')->nullable()->index();
            $table->decimal('price', 20, 2)->default(0);
            $table->decimal('qty', 20, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('landed_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('receipt_id')->nullable()->index();
            $table->string('description');
            $table->decimal('amount', 20, 2);
            $table->string('method')->default('nilai');
            $table->foreignId('account_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('status')->default('draft');
            $table->foreignId('journal_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('vendor_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->index()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('partner_id')->nullable()->index();
            $table->date('date');
            $table->bigInteger('quality')->default(5);
            $table->bigInteger('delivery')->default(5);
            $table->bigInteger('price')->default(5);
            $table->bigInteger('service')->default(5);
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_ratings');
        Schema::dropIfExists('landed_costs');
        Schema::dropIfExists('rfq_bid_lines');
        Schema::dropIfExists('rfq_bids');
    }
};
