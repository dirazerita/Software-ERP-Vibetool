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

        Schema::create('emission_factors', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('code')->index();
            $table->string('name');
            $table->bigInteger('scope')->default(1);
            $table->string('category');
            $table->string('unit');
            $table->decimal('factor', 20, 6);
            $table->string('source')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('emission_entries', function (Blueprint $table) use ($own) {
            $own($table);
            $table->date('date')->index();
            $table->foreignId('emission_factor_id')->nullable()->index();
            $table->bigInteger('scope')->default(1);
            $table->decimal('qty', 20, 4);
            $table->decimal('factor', 20, 6)->default(0);
            $table->decimal('co2e', 20, 4)->default(0);
            $table->foreignId('branch_id')->nullable()->index();
            $table->string('source_type')->nullable();
            $table->foreignId('source_id')->nullable()->index();
            $table->string('description')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
            $table->index(['source_type', 'source_id'], 'emission_entries_source_ix');
        });

        Schema::create('emission_targets', function (Blueprint $table) use ($own) {
            $own($table);
            $table->bigInteger('year')->index();
            $table->decimal('co2e', 20, 2);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('emission_offsets', function (Blueprint $table) use ($own) {
            $own($table);
            $table->date('date');
            $table->string('name');
            $table->string('registry')->nullable();
            $table->string('serial')->nullable();
            $table->decimal('tons', 20, 4);
            $table->decimal('price', 20, 2)->default(0);
            $table->foreignId('partner_id')->nullable()->index();
            $table->date('retired_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('incidents', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->dateTime('occurred_at')->index();
            $table->string('place');
            $table->foreignId('branch_id')->nullable()->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->string('kind')->index()->default('near_miss');
            $table->text('description');
            $table->string('injury')->nullable();
            $table->bigInteger('lost_days')->default(0);
            $table->decimal('cost', 20, 2)->default(0);
            $table->text('direct_cause')->nullable();
            $table->text('root_cause')->nullable();
            $table->dateTime('reported_at')->nullable();
            $table->string('status')->index()->default('terbuka');
            $table->dateTime('closed_at')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('incident_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->string('action');
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('due_date')->nullable();
            $table->date('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('work_permits', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->string('kind');
            $table->string('work');
            $table->string('place');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->foreignId('employee_id')->nullable()->index();
            $table->text('workers')->nullable();
            $table->text('hazards')->nullable();
            $table->json('controls')->nullable();
            $table->string('status')->index()->default('menunggu');
            $table->foreignId('approved_by')->nullable()->index();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('risk_items', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('activity');
            $table->string('hazard');
            $table->string('effect')->nullable();
            $table->bigInteger('likelihood')->default(3);
            $table->bigInteger('severity')->default(3);
            $table->bigInteger('score')->default(9);
            $table->text('controls')->nullable();
            $table->bigInteger('likelihood_after')->default(2);
            $table->bigInteger('severity_after')->default(2);
            $table->bigInteger('score_after')->default(4);
            $table->foreignId('employee_id')->nullable()->index();
            $table->date('review_at')->nullable();
            $table->timestamps();
        });

        Schema::create('safety_inspections', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->string('place');
            $table->foreignId('employee_id')->nullable()->index();
            $table->json('items')->nullable();
            $table->decimal('score', 9, 4)->default(0);
            $table->string('status')->index()->default('selesai');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('ppe_issues', function (Blueprint $table) use ($own) {
            $own($table);
            $table->date('date');
            $table->foreignId('employee_id')->nullable()->index();
            $table->string('item');
            $table->decimal('qty', 20, 2)->default(1);
            $table->string('size')->nullable();
            $table->date('expires_at')->nullable();
            $table->date('returned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('waste_records', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('direction')->index()->default('masuk');
            $table->date('date')->index();
            $table->string('name');
            $table->string('code')->nullable();
            $table->decimal('qty', 20, 4);
            $table->string('unit')->default('kg');
            $table->string('source')->nullable();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('manifest')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->decimal('co2e', 20, 6)->nullable();
        });
        Schema::table('work_centers', function (Blueprint $table) {
            $table->decimal('kwh_per_hour', 20, 4)->default(0);
        });
        Schema::table('vehicles', function (Blueprint $table) {
            $table->foreignId('emission_factor_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropIndex(['emission_factor_id']);
            $table->dropColumn('emission_factor_id');
        });
        Schema::table('work_centers', fn (Blueprint $table) => $table->dropColumn('kwh_per_hour'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('co2e'));
        Schema::dropIfExists('waste_records');
        Schema::dropIfExists('ppe_issues');
        Schema::dropIfExists('safety_inspections');
        Schema::dropIfExists('risk_items');
        Schema::dropIfExists('work_permits');
        Schema::dropIfExists('incident_actions');
        Schema::dropIfExists('incidents');
        Schema::dropIfExists('emission_offsets');
        Schema::dropIfExists('emission_targets');
        Schema::dropIfExists('emission_entries');
        Schema::dropIfExists('emission_factors');
    }
};
