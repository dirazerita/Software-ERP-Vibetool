<?php

namespace Database\Seeders;

use App\Jobs\SendOutbox;
use App\Models\AccountingBook;
use App\Models\AgentTask;
use App\Models\Asset;
use App\Models\Bom;
use App\Models\Configurator;
use App\Models\Consignment;
use App\Models\CourierRate;
use App\Models\CustomsDocument;
use App\Models\DeliveryRoute;
use App\Models\DiningTable;
use App\Models\Disassembly;
use App\Models\Document;
use App\Models\EmissionEntry;
use App\Models\EmissionFactor;
use App\Models\EmissionOffset;
use App\Models\EmissionTarget;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\IotDevice;
use App\Models\IotReading;
use App\Models\KitchenStation;
use App\Models\Lease;
use App\Models\Machine;
use App\Models\ModifierGroup;
use App\Models\Partner;
use App\Models\PaymentBatch;
use App\Models\PpeIssue;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\QuickReply;
use App\Models\RevenueContract;
use App\Models\RfidTag;
use App\Models\RiskItem;
use App\Models\SafetyInspection;
use App\Models\TableBooking;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Models\WasteRecord;
use App\Models\WorkCenter;
use App\Models\WorkPermit;
use App\Services\BookService;
use App\Services\CarbonService;
use App\Services\ConfiguratorService;
use App\Services\ConsignmentService;
use App\Services\CourierService;
use App\Services\CustomsService;
use App\Services\DisassemblyService;
use App\Services\InboxService;
use App\Services\IotService;
use App\Services\Ledger;
use App\Services\PaymentBatchService;
use App\Services\ProductionService;
use App\Services\RestaurantService;
use App\Services\RevenueService;
use App\Services\RouteService;
use App\Services\SafetyService;
use App\Services\StockService;
use App\Services\StudioService;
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
        $this->keuangan();
        $this->lingkungan();
        $this->kotakMasuk();
        $this->studio();
    }

    protected function studio(): void
    {
        $contoh = StudioService::templates();
        $dana = StudioService::saveModule($contoh['biaya']);
        foreach ([['Perbaikan mesin roasting', 9, [['Bearing', 4, 185000], ['Jasa teknisi', 1, 750000]], 'Disetujui'], ['Pameran kopi Surabaya', 20, [['Sewa booth', 1, 4500000], ['Cetak spanduk', 3, 175000], ['Sampel kopi', 40, 12000]], 'Diajukan'], ['Seragam barista', 14, [['Celemek', 12, 95000]], null]] as [$t, $h, $rows, $tahap]) {
            $r = StudioService::save($dana, ['keperluan' => $t, 'dibutuhkan_tanggal' => now()->addDays($h)->format('Y-m-d'), 'rincian' => array_map(fn ($x) => ['uraian' => $x[0], 'jumlah' => $x[1], 'harga' => $x[2]], $rows)]);
            $tahap && StudioService::move($dana, $r, $tahap);
        }
        if ($v = Vehicle::first()) {
            $ins = StudioService::saveModule($contoh['inspeksi']);
            foreach ([['Baik', 'Baik', 'Layak jalan'], ['Baik', 'Kurang', 'Perlu perbaikan']] as $i => [$rem, $ban, $tahap]) {
                StudioService::move($ins, StudioService::save($ins, ['kendaraan' => $v->id, 'tanggal' => now()->subDays($i)->format('Y-m-d'), 'kilometer' => 48210 - $i * 90, 'rem' => $rem, 'ban' => $ban, 'lampu_menyala' => true]), $tahap);
            }
        }
        $keluhan = StudioService::saveModule($contoh['keluhan']);
        StudioService::save($keluhan, ['nama' => 'Rendra', 'telepon' => '081200002222', 'jenis_keluhan' => 'Kiriman terlambat', 'ceritanya' => 'Pesanan dijanjikan Senin, baru sampai Rabu.'], null, 'formulir');
    }

    protected function kotakMasuk(): void
    {
        foreach (['Ucapan terima kasih' => 'Terima kasih, {nama}. Pesanan Anda kami proses hari ini.', 'Minta nomor pesanan' => 'Halo {nama}, boleh minta nomor pesanannya supaya kami periksa?', 'Jam buka' => 'Kami buka Senin sampai Sabtu, jam 8 pagi sampai 5 sore.'] as $k => $v) {
            QuickReply::create(['shortcut' => $k, 'body' => $v]);
        }
        $c = $this->customer[1];
        $chat = [
            ['whatsapp', SendOutbox::phone($c->whatsapp ?: $c->phone ?: '081200001111'), ['nama' => $c->name, 'kontak' => $c->whatsapp ?: $c->phone], [['Pagi, pesanan kami minggu lalu sudah dikirim?', 'masuk', 95], ['Pagi. Sudah berangkat kemarin sore, resinya menyusul.', 'keluar', 80], ['Siap. Sekalian tambah 10 kg Gayo ya.', 'masuk', 12]]],
            ['email', 'dina@kafesenja.test', ['nama' => 'Dina, Kafe Senja', 'kontak' => 'dina@kafesenja.test', 'meta' => ['subjek' => 'Minta daftar harga']], [["Minta daftar harga\n\nHalo, kami kafe baru di Malang. Boleh minta daftar harga biji kopi untuk pembelian 50 kg per bulan?", 'masuk', 200]]],
            ['situs', hash('sha256', 'contoh-obrolan-situs'), ['nama' => 'Pengunjung situs'], [['Apakah bisa kirim ke Kupang?', 'masuk', 45]]],
        ];
        foreach ($chat as [$channel, $id, $who, $rows]) {
            foreach ($rows as $i => [$text, $dir, $ago]) {
                InboxService::receive($channel, $id, $who, ['id' => "contoh-$channel-$i", 'teks' => $text, 'arah' => $dir, 'waktu' => now()->subMinutes($ago)]);
            }
        }
        $p = $this->product['ALT-V60'];
        AgentTask::create(['kind' => 'faktur', 'title' => 'Contoh: faktur dari foto', 'status' => 'usulan', 'user_id' => $this->owner->id ?? User::orderBy('id')->value('id'), 'notes' => 'Ini data contoh. Setelah kunci API diisi, agen membaca foto faktur sendiri.', 'proposal' => ['usulan' => [[
            'jenis' => 'dokumen', 'status' => 'menunggu', 'tipe' => 'faktur_beli', 'partner_id' => $this->vendor[1]->id, 'mitra' => $this->vendor[1]->name, 'source_id' => null, 'reference' => 'FJ-2291', 'date' => now()->subDay()->format('Y-m-d'), 'due_date' => now()->addDays(29)->format('Y-m-d'), 'tax_inclusive' => false, 'discount_amount' => 0, 'shipping' => 0, 'notes' => null,
            'lines' => [['product_id' => $p->id, 'description' => $p->name, 'qty' => 12, 'price' => (float) round($p->cost), 'discount' => 0, 'tax_id' => $p->purchase_tax_id], ['product_id' => null, 'description' => 'Ongkos kirim ekspedisi', 'qty' => 1, 'price' => 75000, 'discount' => 0, 'tax_id' => null]],
            'peringatan' => ['Barang "Ongkos kirim ekspedisi" belum cocok dengan data produk.'],
        ]]]]);
    }

    protected function keuangan(): void
    {
        $vendors = Partner::where('is_vendor', true)->orderBy('id')->get();
        foreach ([['014', '5220012345'], ['008', '1310009988776'], ['002', '034101000123456'], ['009', '0223344556']] as $i => [$code, $number]) {
            isset($vendors[$i]) && $vendors[$i]->update(['bank_code' => $code, 'bank_number' => $number, 'bank_holder' => $vendors[$i]->name]);
        }
        $batch = PaymentBatch::create(['date' => now()->addDays(2), 'account_id' => Ledger::account('bank')->id, 'user_id' => $this->user['keuangan']->id ?? null, 'notes' => 'Tagihan pemasok minggu ini']);
        PaymentBatchService::addBills($batch, PaymentBatchService::bills()->take(3)->pluck('id')->all());

        foreach (Asset::all() as $a) {
            $a->update(['tax_group' => stripos($a->category.' '.$a->name, 'kendaraan') !== false || stripos($a->name, 'mobil') !== false ? 'kel2' : 'kel1']);
        }
        Lease::create(['name' => 'Sewa ruko Dago', 'starts_at' => now()->subMonths(5)->startOfMonth(), 'months' => 36, 'payment' => 8500000, 'rate' => 10]);
        BookService::defaults();
        $month = now()->subMonthNoOverflow()->format('Y-m');
        AccountingBook::all()->each(fn ($b) => BookService::sync($b, $month));

        $customer = Partner::where('is_customer', true)->where('code', '!=', 'UMUM')->orderBy('id')->value('id');
        $c = RevenueContract::create(['name' => 'Mesin espresso dan perawatan setahun', 'partner_id' => $customer, 'date' => now()->subMonths(2), 'price' => 96000000]);
        $machine = $c->obligations()->create(['name' => 'Mesin espresso', 'standalone_price' => 84000000, 'method' => 'sekaligus', 'account_id' => Ledger::account('penjualan')->id]);
        $c->obligations()->create(['name' => 'Perawatan 12 bulan', 'standalone_price' => 18000000, 'method' => 'garis_lurus', 'starts_at' => now()->subMonths(2)->startOfMonth(), 'ends_at' => now()->subMonths(2)->startOfMonth()->addYear()->subDay()]);
        $c->obligations()->create(['name' => 'Pelatihan barista', 'standalone_price' => 6000000, 'method' => 'progres']);
        RevenueService::activate($c);
        RevenueService::satisfy($c->refresh(), $machine->id, now()->subMonths(2)->endOfMonth());
        RevenueService::due();

        $types = ['penerimaan' => ['masuk', 'BC 4.0'], 'pengiriman' => ['keluar', 'BC 4.1']];
        foreach (Document::whereIn('type', array_keys($types))->where('status', 'selesai')->whereNotNull('partner_id')->latest('id')->limit(5)->get() as $i => $d) {
            [$dir, $type] = $types[$d->type];
            $x = CustomsDocument::create(CustomsService::complete(['direction' => $dir, 'doc_type' => $type, 'registration_number' => sprintf('%06d', 41230 + $i), 'registration_date' => $d->date->format('Y-m-d'), 'document_id' => $d->id]));
            CustomsService::fill($x);
            $x->lines()->exists() && CustomsService::finish($x);
        }
    }

    protected function lingkungan(): void
    {
        CarbonService::seed('jamali');
        $f = EmissionFactor::pluck('id', 'code');
        Vehicle::whereNull('emission_factor_id')->update(['emission_factor_id' => $f['RON92']]);
        CarbonService::collect();
        for ($m = 5; $m >= 0; $m--) {
            $d = now()->startOfMonth()->subMonths($m)->addDays(4)->min(now())->format('Y-m-d');
            foreach (['LISTRIK' => 5200 + 310 * sin($m), 'LPG' => 260 + 18 * cos($m), 'GENSET' => 45 + 5 * $m] as $code => $qty) {
                EmissionEntry::create(CarbonService::fill(['date' => $d, 'emission_factor_id' => $f[$code], 'qty' => round($qty)]));
            }
        }
        EmissionTarget::create(['year' => now()->year, 'co2e' => 60]);
        EmissionOffset::create(['date' => now()->subMonth(), 'name' => 'Restorasi mangrove', 'registry' => 'SRN PPI', 'tons' => 5, 'price' => 95000, 'retired_at' => now()->subDays(12)]);
        Product::where('type', 'stok')->where('is_manufactured', false)->where('sku', 'like', 'GRB-%')->update(['co2e' => 5.2]);
        WorkCenter::where('code', 'SGR')->update(['kwh_per_hour' => 14]);

        $e = Employee::orderBy('id')->limit(4)->get();
        $i = Incident::create(['occurred_at' => now()->subDays(41)->setTime(10, 20), 'place' => 'Area sangrai', 'kind' => 'fac', 'employee_id' => $e[1]->id ?? null, 'description' => 'Tangan terkena permukaan panas saat membuka cooling tray.', 'injury' => 'Luka bakar ringan di telapak tangan', 'root_cause' => 'Sarung tangan tahan panas belum tersedia di dekat mesin.']);
        $i->actions()->create(['action' => 'Gantung dua pasang sarung tangan di samping mesin', 'employee_id' => $e[0]->id ?? null, 'due_date' => now()->subDays(35), 'done_at' => now()->subDays(36)]);
        SafetyService::close($i);
        $n = Incident::create(['occurred_at' => now()->subDays(6)->setTime(15, 5), 'place' => 'Gudang bahan', 'kind' => 'near_miss', 'description' => 'Karung kopi hampir jatuh dari tumpukan keempat.']);
        $n->actions()->create(['action' => 'Batasi tumpukan tiga karung dan beri garis batas', 'employee_id' => $e[2]->id ?? null, 'due_date' => now()->addDays(5)]);
        $p = WorkPermit::create(SafetyService::permit(['kind' => 'panas', 'work' => 'Las dudukan cerobong', 'place' => 'Atap pabrik', 'starts_at' => now()->addDay()->setTime(9, 0), 'ends_at' => now()->addDay()->setTime(15, 0), 'employee_id' => $e[0]->id ?? null, 'hazards' => 'Percikan api dan jatuh dari ketinggian']));
        foreach ([['Menyangrai kopi', 'Permukaan dan uap panas', 'Luka bakar', 4, 3, 'Sarung tangan tahan panas, pelindung mesin', 2, 2], ['Menata karung', 'Tumpukan roboh', 'Tertimpa', 3, 4, 'Batas tiga karung, jalur pejalan kaki', 1, 4], ['Mengantar barang', 'Kecelakaan lalu lintas', 'Cedera berat', 3, 5, 'Pemeriksaan harian kendaraan, batas jam mengemudi', 2, 4]] as [$a, $h, $x, $l, $s, $c, $l2, $s2]) {
            RiskItem::create(SafetyService::score(['activity' => $a, 'hazard' => $h, 'effect' => $x, 'likelihood' => $l, 'severity' => $s, 'controls' => $c, 'likelihood_after' => $l2, 'severity_after' => $s2, 'review_at' => now()->addMonths(6)]));
        }
        $list = SafetyService::checklist();
        $list[1] = ['hasil' => 'tidak', 'ket' => 'Satu tabung lewat masa isi'] + $list[1];
        SafetyInspection::create(SafetyService::inspect(['date' => now()->subDays(3)->format('Y-m-d'), 'place' => 'Pabrik', 'employee_id' => $e[0]->id ?? null, 'items' => $list]));
        foreach ($e as $x) {
            PpeIssue::create(['date' => now()->subMonths(4), 'employee_id' => $x->id, 'item' => 'Sepatu keselamatan', 'qty' => 1, 'expires_at' => now()->addMonths(8)]);
        }
        WasteRecord::create(['direction' => 'masuk', 'date' => now()->subDays(80), 'name' => 'Oli bekas', 'code' => 'B105d', 'qty' => 18, 'unit' => 'liter', 'source' => 'Perawatan mesin']);
        WasteRecord::create(['direction' => 'masuk', 'date' => now()->subDays(20), 'name' => 'Ampas kulit ari', 'qty' => 140, 'source' => 'Sangrai']);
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
