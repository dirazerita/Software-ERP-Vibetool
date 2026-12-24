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

        Schema::create('kitchen_stations', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('name');
            $table->json('category_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('dining_tables', function (Blueprint $table) use ($own) {
            $own($table);
            $table->foreignId('pos_register_id')->nullable()->index();
            $table->string('code');
            $table->string('area')->nullable();
            $table->bigInteger('seats')->default(4);
            $table->string('token')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('modifier_groups', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('name');
            $table->json('product_ids')->nullable();
            $table->json('category_ids')->nullable();
            $table->bigInteger('min_pick')->default(0);
            $table->bigInteger('max_pick')->default(1);
            $table->json('options')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('dining_orders', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->foreignId('dining_table_id')->nullable()->index();
            $table->foreignId('pos_register_id')->nullable()->index();
            $table->string('kind')->default('meja');
            $table->string('status')->index()->default('buka');
            $table->string('source')->default('kasir');
            $table->string('customer_name')->nullable();
            $table->string('phone')->nullable();
            $table->bigInteger('guests')->default(1);
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('token')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('dining_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_order_id')->constrained('dining_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->foreignId('kitchen_station_id')->nullable()->index();
            $table->string('name');
            $table->decimal('qty', 20, 4)->default(1);
            $table->decimal('qty_paid', 20, 4)->default(0);
            $table->decimal('price', 20, 2)->default(0);
            $table->json('choices')->nullable();
            $table->string('note')->nullable();
            $table->string('status')->index()->default('antre');
            $table->string('source')->default('kasir');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ready_at')->nullable();
            $table->dateTime('served_at')->nullable();
            $table->timestamps();
        });

        Schema::create('table_bookings', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('name');
            $table->string('phone')->nullable();
            $table->date('date')->index();
            $table->string('time');
            $table->bigInteger('guests')->default(2);
            $table->foreignId('dining_table_id')->nullable()->index();
            $table->string('status')->default('dipesan');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('consignments', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->string('kind');
            $table->foreignId('partner_id')->nullable()->index();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->decimal('commission', 9, 4)->default(0);
            $table->string('status')->default('draft');
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('journal_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('consignment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consignment_id')->constrained('consignments')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4)->default(0);
            $table->decimal('price', 20, 2)->nullable();
            $table->string('lot_number')->nullable();
            $table->timestamps();
        });

        Schema::create('disassemblies', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4)->default(1);
            $table->string('lot_number')->nullable();
            $table->foreignId('warehouse_id')->nullable()->index();
            $table->string('status')->default('draft');
            $table->decimal('cost', 20, 2)->default(0);
            $table->foreignId('journal_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('disassembly_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disassembly_id')->constrained('disassemblies')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->index();
            $table->decimal('qty', 20, 4)->default(0);
            $table->decimal('share', 9, 4)->nullable();
            $table->decimal('value', 20, 2)->default(0);
            $table->string('lot_number')->nullable();
            $table->timestamps();
        });

        Schema::create('courier_rates', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('courier');
            $table->string('service');
            $table->string('origin')->nullable();
            $table->string('destination');
            $table->decimal('first_kg', 20, 2)->default(0);
            $table->decimal('next_kg', 20, 2)->default(0);
            $table->decimal('min_kg', 20, 4)->default(1);
            $table->string('etd')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shipments', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('provider')->default('manual');
            $table->string('courier')->nullable();
            $table->string('courier_name')->nullable();
            $table->string('service')->nullable();
            $table->string('tracking_no')->nullable()->index();
            $table->string('recipient')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('destination_ref')->nullable();
            $table->string('destination_label')->nullable();
            $table->decimal('weight', 20, 4)->default(1);
            $table->decimal('length', 20, 2)->nullable();
            $table->decimal('width', 20, 2)->nullable();
            $table->decimal('height', 20, 2)->nullable();
            $table->decimal('cost', 20, 2)->default(0);
            $table->string('status')->index()->default('draft');
            $table->json('history')->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_routes', function (Blueprint $table) use ($own) {
            $own($table);
            $table->string('number')->index();
            $table->date('date');
            $table->foreignId('vehicle_id')->nullable()->index();
            $table->foreignId('employee_id')->nullable()->index();
            $table->decimal('start_lat', 11, 7)->nullable();
            $table->decimal('start_lng', 11, 7)->nullable();
            $table->string('start_time')->default('08:00');
            $table->decimal('max_weight', 20, 4)->nullable();
            $table->decimal('distance', 20, 2)->default(0);
            $table->bigInteger('minutes')->default(0);
            $table->string('status')->default('draft');
            $table->string('token')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('delivery_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_route_id')->constrained('delivery_routes')->cascadeOnDelete();
            $table->bigInteger('position')->default(0);
            $table->foreignId('document_id')->nullable()->index();
            $table->foreignId('partner_id')->nullable()->index();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->decimal('lat', 11, 7)->nullable();
            $table->decimal('lng', 11, 7)->nullable();
            $table->decimal('weight', 20, 4)->default(0);
            $table->string('open_at')->nullable();
            $table->string('close_at')->nullable();
            $table->string('eta')->nullable();
            $table->decimal('distance', 20, 2)->default(0);
            $table->string('status')->default('menunggu');
            $table->string('received_by')->nullable();
            $table->string('photo')->nullable();
            $table->string('note')->nullable();
            $table->dateTime('done_at')->nullable();
            $table->timestamps();
        });

        Schema::table('warehouses', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->index();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('consignor_id')->nullable()->index();
        });
        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('capacity', 20, 4)->nullable();
        });
        Schema::table('partners', function (Blueprint $table) {
            $table->decimal('lat', 11, 7)->nullable();
            $table->decimal('lng', 11, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('capacity'));
        Schema::table('partners', fn (Blueprint $table) => $table->dropColumn(['lat', 'lng']));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('consignor_id'));
        Schema::table('warehouses', fn (Blueprint $table) => $table->dropColumn('partner_id'));
        Schema::dropIfExists('delivery_stops');
        Schema::dropIfExists('delivery_routes');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('courier_rates');
        Schema::dropIfExists('disassembly_lines');
        Schema::dropIfExists('disassemblies');
        Schema::dropIfExists('consignment_lines');
        Schema::dropIfExists('consignments');
        Schema::dropIfExists('table_bookings');
        Schema::dropIfExists('dining_items');
        Schema::dropIfExists('dining_orders');
        Schema::dropIfExists('modifier_groups');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('kitchen_stations');
    }
};
