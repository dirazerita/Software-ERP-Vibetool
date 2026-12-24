<?php

namespace Database\Seeders;

use App\Models\Bom;
use App\Models\Configurator;
use App\Models\Consignment;
use App\Models\CourierRate;
use App\Models\DeliveryRoute;
use App\Models\DiningTable;
use App\Models\Disassembly;
use App\Models\Document;
use App\Models\IotDevice;
use App\Models\IotReading;
use App\Models\KitchenStation;
use App\Models\Machine;
use App\Models\ModifierGroup;
use App\Models\Partner;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RfidTag;
use App\Models\TableBooking;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Models\WorkCenter;
use App\Services\ConfiguratorService;
use App\Services\ConsignmentService;
use App\Services\CourierService;
use App\Services\DisassemblyService;
use App\Services\IotService;
use App\Services\ProductionService;
use App\Services\RestaurantService;
use App\Services\RouteService;
use App\Services\StockService;
use App\Services\WeighService;
use App\Support\Tenant;

/** Contoh untuk restoran, konsinyasi, kiriman, dan fitur khusus lain. */
trait DemoPerluasan
{
    protected function perluasan(): void
    {
        $this->restoran();
        $this->perdagangan();
        $this->pabrik();
    }

    protected function pabrik(): void
    {
        $roast = WorkCenter::where('code', 'SGR')->first();
        $pack = WorkCenter::where('code', 'KMS')->first();
        $gu = Warehouse::where('code', 'GU')->value('id');
        foreach ([['KOP-GAYO200', 250, 4], ['KOP-TOR200', 180, 3], ['KOP-GAYO200', 400, 9]] as [$sku, $qty, $due]) {
            if ($bom = isset($this->product[$sku]) ? Bom::where('product_id', $this->product[$sku]->id)->value('id') : null) {
                ProductionService::create(['product_id' => $this->product[$sku]->id, 'bom_id' => $bom, 'qty' => $qty, 'planned_start' => now(), 'due_date' => now()->addDays($due), 'warehouse_id' => $gu]);
            }
        }
        $box = Product::create(['sku' => 'HMP-KHUSUS', 'name' => 'Hampers kopi', 'type' => 'stok', 'unit_id' => $this->product['MNM-LATTE']->unit_id, 'sale_price' => 185000, 'is_manufactured' => true]);
        $coffee = collect(['KOP-GAYO200', 'KOP-TOR200'])->map(fn ($s) => $this->product[$s] ?? null)->filter()->values();
        $c = Configurator::create(['name' => 'Hampers kopi', 'product_id' => $box->id, 'base_price' => 85000, 'description' => 'Rancang isi hampers bersama pelanggan. Harga dan bahannya langsung terhitung.', 'price_formula' => 'harga_dasar + harga_pilihan + isi * 78000'] + ConfiguratorService::check([
            'questions' => [['kode' => 'isi', 'tanya' => 'Isi kopi (bungkus)', 'jenis' => 'angka', 'min' => 1, 'maks' => 12, 'awal' => 3], ['kode' => 'kotak', 'tanya' => 'Kotak', 'jenis' => 'pilihan'], ['kode' => 'kartu', 'tanya' => 'Kartu ucapan', 'jenis' => 'ya']],
            'options' => [['kode' => 'kotak', 'nama' => 'Karton', 'harga' => 0], ['kode' => 'kotak', 'nama' => 'Kayu', 'harga' => 65000], ['kode' => 'kartu', 'nama' => 'Kartu', 'harga' => 7500]],
            'rules' => [['bila' => "kotak = 'karton' dan isi > 8", 'pesan' => 'Kotak karton paling banyak memuat 8 bungkus.']],
            'price_formula' => 'harga_dasar + harga_pilihan + isi * 78000',
            'components' => [['product_id' => $coffee[0]->id, 'jumlah' => 'isi', 'bila' => null]],
            'operations' => [['nama' => 'Rangkai hampers', 'work_center_id' => $pack->id, 'menit' => '6 + isi * 1.5', 'bila' => null]],
        ]));
        ConfiguratorService::quote($c, ['isi' => 6, 'kotak' => 'Kayu', 'kartu' => true], 25, Partner::where('is_customer', true)->orderBy('id')->value('id'));

        $machine = Machine::where('code', 'MSN-001')->value('id');
        $oven = IotDevice::create(['code' => 'SNS-SGR', 'name' => 'Sensor roaster 15 kg', 'kind' => 'mesin', 'machine_id' => $machine, 'work_center_id' => $roast->id, 'limits' => [['ukuran' => 'suhu', 'min' => 150, 'maks' => 225, 'tindakan' => 'beri_tahu']]]);
        for ($i = 24; $i > 0; $i--) {
            foreach (['suhu' => 196 + 9 * sin($i / 2), 'getaran' => 2.1 + 0.3 * cos($i)] as $metric => $value) {
                IotReading::create(['iot_device_id' => $oven->id, 'metric' => $metric, 'value' => round($value, 1), 'at' => now()->subMinutes($i * 5)]);
            }
        }
        IotService::ingest($oven, ['data' => ['status' => 'jalan', 'suhu' => 204.5, 'getaran' => 2.2]]);
        IotService::ingest($oven, ['data' => ['suhu' => 231.4]]);
        IotDevice::create(['code' => 'SNS-GDG', 'name' => 'Suhu gudang bahan', 'kind' => 'sensor', 'warehouse_id' => $gu, 'limits' => [['ukuran' => 'suhu', 'min' => null, 'maks' => 30, 'tindakan' => 'beri_tahu']]]);
        IotDevice::create(['code' => 'RFD-01', 'name' => 'Pembaca RFID gudang', 'kind' => 'rfid', 'mode' => 'hitung', 'warehouse_id' => $gu]);
        $scale = IotDevice::create(['code' => 'TMB-01', 'name' => 'Timbangan gudang', 'kind' => 'timbangan', 'warehouse_id' => $gu]);
        IotService::ingest($scale, ['baris' => 'ST,GS,+0024.60kg']);
        foreach (range(1, 6) as $i) {
            RfidTag::create(['epc' => sprintf('E28011700000020F6A8B%04X', $i), 'product_id' => $coffee[0]->id, 'qty' => 24, 'warehouse_id' => $gu]);
        }
        $green = Product::where('type', 'stok')->where('is_manufactured', false)->orderBy('id')->first();
        $vendor = Partner::where('is_vendor', true)->orderBy('id')->value('id');
        WeighService::once(['product_id' => $green->id, 'partner_id' => $vendor, 'iot_device_id' => $scale->id], 61.4, 1.2);
        $truck = WeighService::first(['vehicle_plate' => 'D 8812 KH', 'driver' => 'Asep', 'product_id' => $green->id, 'partner_id' => $vendor], 6420);
        WeighService::second($truck, 3180);
        WeighService::first(['vehicle_plate' => 'B 9077 TX', 'driver' => 'Joko', 'product_id' => $green->id, 'partner_id' => $vendor], 7150);
    }

    protected function restoran(): void
    {
        Tenant::require()->saveSettings(['resto.service' => 5, 'resto.qr' => true]);
        Tenant::set(Tenant::require()->refresh());
        $drinks = $this->product['MNM-LATTE']->category_id;
        $food = ProductCategory::create(['name' => 'Makanan'])->id;
        foreach ([['MKN-NASGOR', 'Nasi goreng kampung', 32000], ['MKN-ROTI', 'Roti bakar cokelat', 24000], ['MKN-KENTANG', 'Kentang goreng', 22000]] as [$sku, $name, $price]) {
            $this->product[$sku] = Product::create(['sku' => $sku, 'name' => $name, 'type' => 'jasa', 'category_id' => $food, 'unit_id' => $this->product['MNM-LATTE']->unit_id, 'sale_price' => $price, 'is_purchased' => false, 'shop_visible' => true]);
        }
        foreach (['MNM-LATTE', 'MNM-AMERICANO'] as $sku) {
            $this->product[$sku]->update(['shop_visible' => true]);
        }
        KitchenStation::create(['name' => 'Bar', 'category_ids' => [$drinks]]);
        KitchenStation::create(['name' => 'Dapur', 'category_ids' => [$food]]);
        ModifierGroup::create(['name' => 'Ukuran', 'category_ids' => [$drinks], 'min_pick' => 1, 'max_pick' => 1, 'options' => [['nama' => 'Reguler', 'harga' => 0], ['nama' => 'Besar', 'harga' => 6000]]]);
        ModifierGroup::create(['name' => 'Tingkat pedas', 'product_ids' => [$this->product['MKN-NASGOR']->id], 'max_pick' => 1, 'options' => [['nama' => 'Tidak pedas', 'harga' => 0], ['nama' => 'Sedang', 'harga' => 0], ['nama' => 'Pedas', 'harga' => 0]]]);
        $table = [];
        foreach ([['A1', 'Dalam', 2], ['A2', 'Dalam', 4], ['A3', 'Dalam', 4], ['A4', 'Dalam', 6], ['T1', 'Teras', 4], ['T2', 'Teras', 4]] as [$code, $area, $seats]) {
            $table[$code] = DiningTable::create(['code' => $code, 'area' => $area, 'seats' => $seats]);
        }
        $size = ModifierGroup::where('name', 'Ukuran')->value('id');
        $a = RestaurantService::open($table['A2'], 'meja', ['customer_name' => 'Rina', 'guests' => 3]);
        RestaurantService::add($a, $this->product['MNM-LATTE']->id, 2, [$size => ['Besar']]);
        RestaurantService::add($a, $this->product['MKN-NASGOR']->id, 1, [], 'Tanpa bawang goreng');
        RestaurantService::send($a);
        RestaurantService::advance($a->items()->first());
        $b = RestaurantService::open($table['T1'], 'meja', ['guests' => 2]);
        RestaurantService::add($b, $this->product['MNM-AMERICANO']->id, 1, [$size => ['Reguler']], null, 'qr', 'menunggu');
        TableBooking::create(['name' => 'Keluarga Santoso', 'phone' => '081100000200', 'date' => now()->format('Y-m-d'), 'time' => '19:00', 'guests' => 6, 'dining_table_id' => $table['A4']->id]);
    }

    protected function perdagangan(): void
    {
        // Titik peta contoh di sekitar Surabaya.
        Tenant::require()->saveSettings(['hr.office.lat' => -7.2905, 'hr.office.lng' => 112.7398]);
        Tenant::set(Tenant::require()->refresh());
        foreach ([[-7.2653, 112.7425], [-7.3305, 112.7680], [-7.2458, 112.7378], [-7.4478, 112.7183], [-7.2890, 112.6750], [-7.1609, 112.6536]] as $i => [$lat, $lng]) {
            $this->customer[$i]->update(['lat' => $lat, 'lng' => $lng]);
        }
        $c = Consignment::create(['date' => now()->subDays(6), 'kind' => 'kirim', 'partner_id' => $this->customer[3]->id]);
        $c->lines()->create(['product_id' => $this->product['ALT-V60']->id, 'qty' => 6]);
        ConsignmentService::post($c);
        $s = Consignment::create(['date' => now()->subDay(), 'kind' => 'laku', 'partner_id' => $this->customer[3]->id, 'commission' => 15]);
        $s->lines()->create(['product_id' => $this->product['ALT-V60']->id, 'qty' => 2]);
        ConsignmentService::post($s);
        $mug = $this->product['TTP-MUG'] = Product::create(['sku' => 'TTP-MUG', 'name' => 'Mug keramik titipan', 'type' => 'stok', 'category_id' => $this->product['ALT-V60']->category_id, 'unit_id' => $this->product['ALT-V60']->unit_id, 'sale_price' => 65000, 'is_purchased' => false]);
        $t = Consignment::create(['date' => now()->subDays(5), 'kind' => 'terima', 'partner_id' => $this->vendor[1]->id]);
        $t->lines()->create(['product_id' => $mug->id, 'qty' => 24, 'price' => 42000]);
        ConsignmentService::post($t);
        $this->doc('faktur_jual', $this->customer[5], [['TTP-MUG', 5]], now()->subDays(2), ['update_stock' => true]);

        $d = Disassembly::create(['date' => now()->subDays(3), 'product_id' => $this->product['ALT-GRIND']->id, 'qty' => 1, 'warehouse_id' => StockService::defaultWarehouse(), 'notes' => 'Grinder pajangan dibongkar untuk suku cadang.']);
        foreach ([['SCG-BURR', 'Burr baja grinder', 60], ['SCG-BODI', 'Bodi grinder', 40]] as [$sku, $name, $share]) {
            $part = Product::create(['sku' => $sku, 'name' => $name, 'type' => 'stok', 'category_id' => $this->product['ALT-GRIND']->category_id, 'unit_id' => $this->product['ALT-GRIND']->unit_id, 'is_sold' => false]);
            $d->lines()->create(['product_id' => $part->id, 'qty' => 1, 'share' => $share]);
        }
        DisassemblyService::post($d);

        foreach ([['JNE', 'REG', 'Malang', 11000, '2 hari'], ['JNE', 'YES', 'Malang', 19000, '1 hari'], ['SiCepat', 'REG', 'Malang', 10500, '1-2 hari'], ['JNE', 'REG', 'Jakarta', 20000, '2-3 hari'], ['SiCepat', 'GOKIL', 'Jakarta', 9000, '3-5 hari'], ['JNE', 'REG', 'Denpasar', 24000, '2-3 hari'], ['Armada sendiri', 'Harian', 'Gresik', 15000, 'Hari yang sama']] as [$k, $l, $to, $price, $etd]) {
            CourierRate::create(['courier' => $k, 'service' => $l, 'origin' => 'Surabaya', 'destination' => $to, 'first_kg' => $price, 'next_kg' => $price, 'etd' => $etd]);
        }
        $sent = Document::where('type', 'pengiriman')->where('status', 'selesai')->latest('id')->limit(6)->get();
        $k = CourierService::fromDocument($sent[0]);
        CourierService::fromDocument($sent->last(), 'JNE', 'JP0000000001');
        $k->update(['courier_name' => null]);
        $vehicle = Vehicle::where('status', 'aktif')->first();
        $vehicle?->update(['capacity' => 800]);
        $waiting = array_slice(array_keys(RouteService::waiting()), 0, 5);
        if ($vehicle && $waiting) {
            RouteService::plan(['tanggal' => now()->format('Y-m-d'), 'surat' => $waiting, 'kendaraan' => [$vehicle->id], 'berangkat' => '08:00']);
            DeliveryRoute::latest('id')->first()?->update(['status' => 'jalan']);
        }
    }
}
