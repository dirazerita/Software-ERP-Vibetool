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

        Schema::create('configurators', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('name');
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('base_price', 20, 2)->default(0);
            $table->text('price_formula')->nullable();
            $table->text('description')->nullable();
            $table->json('questions')->nullable();
            $table->json('options')->nullable();
            $table->json('rules')->nullable();
            $table->json('components')->nullable();
            $table->json('operations')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('configurations', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->foreignId('configurator_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->json('answers')->nullable();
            $table->text('summary')->nullable();
            $table->decimal('qty', 20, 4)->default(1);
            $table->decimal('price', 20, 2)->default(0);
            $table->decimal('cost', 20, 2)->default(0);
            $table->json('materials')->nullable();
            $table->json('steps')->nullable();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('bom_id')->nullable()->index();
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('production_order_id')->nullable()->index();
            $table->string('status')->default('draft');
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('iot_devices', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('code');
            $table->string('name');
            $table->string('kind')->default('mesin');
            $table->string('token')->nullable()->index();
            $table->foreignId('machine_id')->nullable()->index();
            $table->foreignId('work_center_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->foreignId('location_id')->nullable()->index();
            $table->string('mode')->nullable();
            $table->json('state')->nullable();
            $table->json('limits')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('iot_readings', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('iot_device_id')->nullable()->index();
            $table->string('metric')->index();
            $table->decimal('value', 20, 4)->default(0);
            $table->dateTime('at')->index();
            $table->timestamps();
            $table->index(['iot_device_id', 'metric', 'at'], 'iot_readings_deret_ix');
        });

        Schema::create('iot_alerts', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('iot_device_id')->nullable()->index();
            $table->string('metric');
            $table->decimal('value', 20, 4)->default(0);
            $table->string('message');
            $table->string('status')->index()->default('baru');
            $table->foreignId('maintenance_order_id')->nullable()->index();
            $table->dateTime('handled_at')->nullable();
            $table->foreignId('user_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('rfid_tags', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('epc')->index();
            $table->foreignId('product_id')->nullable()->index();
            $table->string('lot_number')->nullable();
            $table->decimal('qty', 20, 4)->default(1);
            $table->foreignId('asset_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->foreignId('location_id')->nullable()->index();
            $table->dateTime('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('weighings', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('iot_device_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('document_id')->nullable()->index();
            $table->string('vehicle_plate')->nullable();
            $table->string('driver')->nullable();
            $table->decimal('gross', 20, 4)->nullable();
            $table->decimal('tare', 20, 4)->nullable();
            $table->decimal('net', 20, 4)->nullable();
            $table->string('unit')->default('kg');
            $table->dateTime('gross_at')->nullable();
            $table->dateTime('tare_at')->nullable();
            $table->string('status')->default('menunggu');
            $table->foreignId('user_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('work_centers', function (Blueprint $table) {
            $table->string('shift_start')->default('08:00');
            $table->bigInteger('slots')->default(1);
        });
        Schema::table('production_orders', function (Blueprint $table) {
            $table->date('due_date')->nullable();
        });
        Schema::table('production_operations', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->bigInteger('slot')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('production_operations', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at', 'slot']));
        Schema::table('production_orders', fn (Blueprint $table) => $table->dropColumn('due_date'));
        Schema::table('work_centers', fn (Blueprint $table) => $table->dropColumn(['shift_start', 'slots']));
        Schema::dropIfExists('weighings');
        Schema::dropIfExists('rfid_tags');
        Schema::dropIfExists('iot_alerts');
        Schema::dropIfExists('iot_readings');
        Schema::dropIfExists('iot_devices');
        Schema::dropIfExists('configurations');
        Schema::dropIfExists('configurators');
    }
};
