<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Filament\Pages\Pos\Restoran;
use App\Models\Consignment;
use App\Models\CourierRate;
use App\Models\DeliveryRoute;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\Disassembly;
use App\Models\Document;
use App\Models\KitchenStation;
use App\Models\ModifierGroup;
use App\Models\Partner;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Shipment;
use App\Models\Vehicle;
use App\Services\ConsignmentService;
use App\Services\CourierService;
use App\Services\DisassemblyService;
use App\Services\DocumentService;
use App\Services\DropshipService;
use App\Services\PosService;
use App\Services\RestaurantService;
use App\Services\RouteService;
use App\Services\StockService;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\ErpTestCase;

/** Restoran, konsinyasi, dropship, bongkar barang, kurir, dan rute kirim. */
class PerdaganganTest extends ErpTestCase
{
    protected function shift(): PosSession
    {
        return PosService::open(PosRegister::value('id'), 100000);
    }

    public function test_restoran_dari_meja_sampai_bayar_terpisah(): void
    {
        $this->company->saveSettings(['resto.service' => 10]);
        Tenant::set($this->company->refresh());
        $cat = ProductCategory::create(['name' => 'Minuman']);
        $kopi = $this->product(['name' => 'Kopi', 'type' => 'jasa', 'sale_price' => 20000, 'category_id' => $cat->id]);
        $biji = $this->product(['name' => 'Beras', 'sale_price' => 0]);
        $this->stock($biji, 10, 10000);
        // Menu yang memakai bahan: paket berisi resepnya, stok bahan berkurang saat dibayar.
        $nasi = $this->product(['name' => 'Nasi goreng', 'type' => 'paket', 'sale_price' => 30000]);
        $nasi->kits()->create(['component_id' => $biji->id, 'qty' => 0.2]);
        $ukuran = ModifierGroup::create(['name' => 'Ukuran', 'category_ids' => [$cat->id], 'min_pick' => 1, 'max_pick' => 1, 'options' => [['nama' => 'Biasa', 'harga' => 0], ['nama' => 'Besar', 'harga' => 5000]]]);
        KitchenStation::create(['name' => 'Dapur']);
        $bar = KitchenStation::create(['name' => 'Bar', 'category_ids' => [$cat->id]]);
        [$a, $b] = [DiningTable::create(['code' => '1']), DiningTable::create(['code' => '2'])];

        $o = RestaurantService::open($a);
        $this->assertSame($o->id, RestaurantService::open($a)->id);
        $this->assertThrows(fn () => RestaurantService::add($o, $kopi->id, 1), BizException::class);
        $i = RestaurantService::add($o, $kopi->id, 2, [$ukuran->id => ['Besar']]);
        $n = RestaurantService::add($o, $nasi->id, 1);
        $this->assertSame([25000.0, $bar->id, 'Kopi (Besar)'], [$i->price, $i->kitchen_station_id, $i->name]);
        $s = $this->shift();
        $this->assertThrows(fn () => RestaurantService::pay($o, $s, [['cara' => 'tunai', 'jumlah' => 1e6]]), BizException::class);
        RestaurantService::send($o);
        foreach (['dimasak', 'siap', 'diantar'] as $want) {
            $this->assertSame($want, RestaurantService::advance($i->refresh())->status);
        }
        RestaurantService::move($o, $b);
        $this->assertSame($b->id, (int) $o->refresh()->dining_table_id);
        // 2 x 25.000 + 30.000 + pelayanan 10%.
        $this->assertEqualsWithDelta(88000, RestaurantService::bill($o)['total'], 0.01);
        $first = RestaurantService::pay($o, $s, [['cara' => 'tunai', 'jumlah' => 50000]], [$i->id => 1]);
        $this->assertEqualsWithDelta(27500, $first['total'], 0.01);
        $this->assertSame('buka', $o->refresh()->status);
        $rest = RestaurantService::pay($o, $s, [['cara' => 'qris', 'jumlah' => 60500]]);
        $this->assertEqualsWithDelta(60500, $rest['total'], 0.01);
        $this->assertSame('selesai', $o->refresh()->status);
        $this->assertEqualsWithDelta(9.8, $biji->refresh()->qty_on_hand, 0.0001);
        $this->assertBooksOk();
    }

    public function test_tamu_memesan_lewat_qr_dan_kasir_menerimanya(): void
    {
        $menu = $this->product(['name' => 'Teh', 'type' => 'jasa', 'sale_price' => 8000, 'shop_visible' => true]);
        $rahasia = $this->product(['name' => 'Bahan dapur', 'type' => 'jasa', 'sale_price' => 1000]);
        $t = DiningTable::create(['code' => '7']);
        $this->get(route('meja', $t->token))->assertOk()->assertSee('sedang tutup');
        $this->company->saveSettings(['resto.qr' => true]);
        $this->shift();
        $this->get(route('meja', $t->token))->assertOk()->assertSee('Teh')->assertDontSee('Bahan dapur');
        $this->post(route('meja', $t->token), ['nama' => 'Dina', 'isi' => json_encode([['id' => $menu->id, 'qty' => 2, 'harga' => 1], ['id' => $rahasia->id, 'qty' => 1]])])->assertSessionHas('ok');
        $o = DiningOrder::first();
        $this->assertSame(['qr', 1, 'menunggu', 8000.0], [$o->source, $o->items->count(), $o->items[0]->status, $o->items[0]->price]);
        $this->post(route('meja.panggil', $t->token), ['untuk' => 'tagihan'])->assertSessionHas('ok');
        $this->assertSame('tagihan', RestaurantService::calls($t)['untuk']);
        Livewire::test(Restoran::class)->assertSee('Minta tagihan')->call('bukaMeja', $t->id)->assertSet('pesanan', $o->id)->call('kirim')->call('bukaKasir')->set('cara', 'qris')->call('bayar')->assertSet('struk.total', 16000.0)->call('selesai')->assertSet('pesanan', null);
        $this->assertSame('selesai', $o->refresh()->status);
        $this->get(route('meja', 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'))->assertNotFound();
    }

    public function test_konsinyasi_keluar_dan_masuk(): void
    {
        $toko = $this->customer();
        $p = $this->product(['sale_price' => 50000]);
        $this->stock($p, 20, 30000);
        $make = function (string $kind, Partner $partner, Product $p, float $qty, ?float $price = null, float $commission = 0) {
            $c = Consignment::create(['date' => now(), 'kind' => $kind, 'partner_id' => $partner->id, 'commission' => $commission]);
            $qty && $c->lines()->create(['product_id' => $p->id, 'qty' => $qty, 'price' => $price]);

            return $c;
        };
        ConsignmentService::post($make('kirim', $toko, $p, 8));
        $this->assertEqualsWithDelta(8, StockService::onHand($p->id, ConsignmentService::warehouse($toko)->id), 0.001);
        $this->assertEqualsWithDelta(20, $p->refresh()->qty_on_hand, 0.001);
        $laku = $make('laku', $toko, $p, 3, null, 20);
        ConsignmentService::post($laku);
        $this->assertEqualsWithDelta(3 * 50000 * 0.8, $laku->refresh()->document->total, 0.01);
        $this->assertEqualsWithDelta(90000, $this->saldo('hpp'), 0.01);
        $this->assertThrows(fn () => ConsignmentService::post($make('laku', $toko, $p, 6)), BizException::class);
        ConsignmentService::post($make('tarik', $toko, $p, 5));
        $this->assertEqualsWithDelta(0, StockService::onHand($p->id, ConsignmentService::warehouse($toko)->id), 0.001);
        ConsignmentService::cancel($laku);
        $this->assertEqualsWithDelta(0, $this->saldo('hpp'), 0.01);

        // Titipan mitra: tidak ada nilai di neraca sampai terjual dan disetor.
        $mitra = $this->vendor();
        $m = $this->product(['name' => 'Keripik titipan', 'sale_price' => 15000]);
        ConsignmentService::post($make('terima', $mitra, $m, 10, 9000));
        $this->assertSame(0.0, (float) $m->refresh()->stock_value);
        $this->assertThrows(fn () => ConsignmentService::post($make('terima', $mitra, $p, 1)), BizException::class);
        $this->assertThrows(fn () => $this->stock($m, 1, 9000), BizException::class);
        $this->doc('faktur_jual', $toko, [['product_id' => $m->id, 'qty' => 4]], ['update_stock' => true]);
        $setor = $make('setor', $mitra, $m, 0);
        ConsignmentService::fill($setor);
        $this->assertEqualsWithDelta(4, $setor->lines()->first()->qty, 0.001);
        ConsignmentService::post($setor);
        $this->assertEqualsWithDelta(36000, $this->saldo('hpp'), 0.01);
        $this->assertSame([], ConsignmentService::unsettled($mitra->id));
        $this->assertBooksOk();
    }

    public function test_dropship_dari_pesanan_sampai_surat_jalan(): void
    {
        $v = $this->vendor();
        $p = $this->product(['vendor_id' => $v->id, 'cost' => 60000, 'sale_price' => 100000]);
        $so = $this->doc('pesanan_jual', $this->customer(['address' => 'Jl. Melati 1']), [['product_id' => $p->id, 'qty' => 3]]);
        $po = DropshipService::order($so)->first();
        $this->assertStringContainsString('Jl. Melati 1', $po->ship_address);
        $this->assertThrows(fn () => DropshipService::order($so), BizException::class);
        DocumentService::submit($po);
        $sj = DropshipService::shipped($po->refresh(), 'JNE', 'jp123');
        $this->assertSame(['selesai', 'JP123'], [$sj->status, Shipment::where('document_id', $sj->id)->value('tracking_no')]);
        $this->assertEqualsWithDelta(3, $so->lines()->first()->qty_done, 0.001);
        $this->assertEqualsWithDelta(0, $p->refresh()->qty_on_hand, 0.001);
        $this->assertEqualsWithDelta(180000, $this->saldo('hpp'), 0.01);
        $this->assertBooksOk();
    }

    public function test_bongkar_barang_membagi_nilai_tepat(): void
    {
        [$pc, $ram, $case] = [$this->product(['name' => 'PC']), $this->product(['name' => 'RAM', 'cost' => 300000]), $this->product(['name' => 'Casing', 'cost' => 100000])];
        $this->stock($pc, 3, 1000001);
        $d = Disassembly::create(['date' => now(), 'product_id' => $pc->id, 'qty' => 1, 'warehouse_id' => StockService::defaultWarehouse()]);
        $d->lines()->create(['product_id' => $ram->id, 'qty' => 2]);
        $d->lines()->create(['product_id' => $case->id, 'qty' => 1]);
        DisassemblyService::post($d);
        $this->assertEqualsWithDelta(1000001, $ram->refresh()->stock_value + $case->refresh()->stock_value, 0.001);
        $this->assertEqualsWithDelta(round(1000001 * 6 / 7, 2), $ram->stock_value, 0.01);
        $this->assertBooksOk();
        DisassemblyService::cancel($d->refresh());
        $this->assertEqualsWithDelta(3, $pc->refresh()->qty_on_hand, 0.001);
        $this->assertEqualsWithDelta(3000003, $pc->stock_value, 0.01);
        $this->assertBooksOk();
    }

    public function test_tarif_dan_pelacakan_kurir(): void
    {
        CourierRate::create(['courier' => 'Kargo A', 'service' => 'REG', 'destination' => 'Malang', 'first_kg' => 10000, 'next_kg' => 8000]);
        $s = Shipment::create(['date' => now(), 'recipient' => 'Budi', 'phone' => '081234567890', 'city' => 'malang', 'weight' => 2.2, 'length' => 30, 'width' => 30, 'height' => 30]);
        // Berat volume 4,5 kg dibulatkan menjadi 5 kg.
        $this->assertEqualsWithDelta(42000, CourierService::compare($s)[0]['harga'], 0.01);
        $this->assertThrows(fn () => CourierService::choose($s, 'palsu'), BizException::class);

        $this->company->saveSettings(['shipping.provider' => 'rajaongkir', 'shipping.key' => 'kunci', 'shipping.origin' => 'Darmo, Surabaya']);
        Tenant::set($this->company->refresh());
        Http::fake([
            'rajaongkir.komerce.id/api/v1/destination/*' => Http::response(['meta' => ['code' => 200], 'data' => [['id' => 777, 'label' => 'LOWOKWARU, MALANG']]]),
            'rajaongkir.komerce.id/api/v1/calculate/*' => Http::response(['meta' => ['code' => 200], 'data' => [['name' => 'JNE', 'code' => 'jne', 'service' => 'REG', 'cost' => 30000, 'etd' => '2 day']]]),
            'rajaongkir.komerce.id/api/v1/track/*' => Http::sequence()->push(['meta' => ['code' => 404]], 404)->push(['data' => ['delivered' => true, 'manifest' => [['manifest_date' => '2026-12-20', 'manifest_time' => '10:00:00', 'manifest_description' => 'Diterima Budi', 'city_name' => 'MALANG'], ['manifest_date' => '2026-12-19', 'manifest_time' => '08:00:00', 'manifest_description' => 'Berangkat', 'city_name' => 'SURABAYA']]]]),
        ]);
        $all = CourierService::options($s);
        $this->assertCount(2, $all);
        $this->assertStringContainsString('JNE REG', reset($all));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'calculate') ? $r->hasHeader('key', 'kunci') && $r['weight'] === 4500 && $r['destination'] === '777' : true);
        CourierService::choose($s, array_key_first($all));
        $this->assertSame(['jne', 30000.0, 'siap'], [$s->courier, $s->cost, $s->status]);
        CourierService::send($s, ' jp001 ');
        $this->assertThrows(fn () => CourierService::track($s), BizException::class);
        CourierService::track($s->refresh());
        $this->assertSame(['terkirim', 'Berangkat SURABAYA'], [$s->status, $s->history[0]['ket']]);
        Http::assertSent(fn ($r) => ! str_contains($r->url(), 'waybill') || $r['last_phone_number'] === '67890');

        $this->company->saveSettings(['shipping.provider' => 'biteship', 'shipping.key' => 'biteship_test.x']);
        Tenant::set($this->company->refresh());
        Http::fake(['api.biteship.com/v1/maps/*' => Http::response(['areas' => [['id' => 'IDNP1', 'name' => 'Malang']]]), 'api.biteship.com/v1/rates/*' => Http::response(['success' => true, 'pricing' => [['courier_name' => 'SiCepat', 'courier_code' => 'sicepat', 'courier_service_name' => 'BEST', 'price' => 21000, 'duration' => '1 days']]]),
            'api.biteship.com/v1/trackings/*' => Http::response(['status' => 'onHold', 'history' => [['note' => 'Alamat tidak lengkap', 'updated_at' => '2026-12-21T09:00:00+07:00']]])]);
        $b = Shipment::create(['date' => now(), 'recipient' => 'Sari', 'city' => 'Malang', 'weight' => 1, 'courier' => 'sicepat', 'tracking_no' => 'X1', 'status' => 'dikirim']);
        $this->assertSame('SiCepat', collect(CourierService::compare($b))->last()['kurir']);
        $this->assertSame(1, CourierService::trackAll());
        $this->assertSame('masalah', $b->refresh()->status);
    }

    public function test_rute_dibagi_menurut_muatan_dan_jam_buka(): void
    {
        $depot = ['lat' => 0.0, 'lng' => 0.0];
        $at = fn ($k, $lat, $lng, $more = []) => $more + ['kunci' => $k, 'lat' => $lat, 'lng' => $lng, 'weight' => 10];
        // Empat titik segaris yang diacak: urutan terbaik adalah menyusuri garisnya.
        $line = [$at(3, 0, 0.03), $at(1, 0, 0.01), $at(4, 0, 0.04), $at(2, 0, 0.02)];
        $best = RouteService::evaluate($depot, RouteService::improve($depot, $line, 480), 480);
        $this->assertEqualsWithDelta(2 * RouteService::km($depot, $at(0, 0, 0.04)), $best['km'], 0.001);
        // Muatan 20 per mobil: dua arah berlawanan, masing-masing satu mobil.
        $routes = RouteService::assign($depot, [$at(1, 0, 0.05), $at(2, 0, 0.06), $at(3, 0, -0.05), $at(4, 0, -0.06)], [20.0, 20.0], 480);
        $sets = array_map(fn ($r) => collect($r)->pluck('kunci')->sort()->values()->all(), $routes);
        sort($sets);
        $this->assertSame([[1, 2], [3, 4]], $sets);
        // Toko terjauh tutup jam 08.30, jadi harus didatangi dulu.
        $early = RouteService::improve($depot, [$at(1, 0, 0.02), $at(2, 0, 0.06, ['close_at' => '08:30'])], 480);
        $this->assertSame(2, $early[0]['kunci']);
    }

    public function test_pengemudi_melapor_dari_tautan_rute(): void
    {
        Storage::fake('local');
        $this->company->saveSettings(['hr.office.lat' => -7.29, 'hr.office.lng' => 112.74]);
        Tenant::set($this->company->refresh());
        $p = $this->product(['weight' => 2]);
        $this->stock($p, 50, 1000);
        $ids = [];
        foreach ([[-7.25, 112.75], [-7.30, 112.70], [-7.26, 112.76]] as $i => [$lat, $lng]) {
            $so = $this->doc('pesanan_jual', $this->customer(['name' => 'Toko '.$i, 'lat' => $lat, 'lng' => $lng]), [['product_id' => $p->id, 'qty' => 5]]);
            $ids[] = DocumentService::submit(DocumentService::convert($so, 'pengiriman'))->id;
        }
        $car = Vehicle::create(['plate' => 'L 1 AB', 'name' => 'Mobil box', 'capacity' => 100]);
        $this->assertSame('1 rute disusun.', RouteService::plan(['tanggal' => now()->format('Y-m-d'), 'surat' => $ids, 'kendaraan' => [$car->id], 'berangkat' => '08:00']));
        $r = DeliveryRoute::first();
        $this->assertSame([3, 10.0, []], [$r->stops()->count(), $r->stops()->first()->weight, RouteService::waiting()]);
        $this->assertGreaterThan(0, $r->distance);
        $stops = $r->stops()->orderBy('position')->get();
        $this->post(route('antar.lapor', [$r->token, $stops[0]->id]), ['hasil' => 'terkirim', 'penerima' => 'Ani'])->assertSessionHas('galat');
        RouteService::start($r);
        $this->get(route('antar', $r->token))->assertOk()->assertSee($stops[0]->name);
        $this->post(route('antar.lapor', [$r->token, $stops[0]->id]), ['hasil' => 'terkirim', 'penerima' => 'Ani', 'foto' => UploadedFile::fake()->image('bukti.jpg')])->assertSessionHas('ok');
        $this->post(route('antar.lapor', [$r->token, $stops[1]->id]), ['hasil' => 'gagal'])->assertSessionHasErrors('catatan');
        $this->post(route('antar.lapor', [$r->token, $stops[1]->id]), ['hasil' => 'gagal', 'catatan' => 'Toko tutup']);
        $this->post(route('antar.lapor', [$r->token, $stops[2]->id]), ['hasil' => 'terkirim', 'penerima' => 'Bu Rt']);
        $this->assertSame('selesai', $r->refresh()->status);
        $this->assertSame('Ani', Document::find($stops[0]->document_id)->meta['diterima']['oleh']);
        $this->assertCount(1, RouteService::waiting());
        $this->get(route('berkas.antar', $stops[0]->id))->assertOk();
    }
}
