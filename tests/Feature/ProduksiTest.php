<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Filament\Pages\Manufaktur\PabrikLangsung;
use App\Filament\Pages\Penjualan\Konfigurator;
use App\Filament\Pages\Persediaan\HitungRfid;
use App\Filament\Pages\Persediaan\Timbang;
use App\Models\Bom;
use App\Models\Configuration;
use App\Models\Configurator;
use App\Models\IotAlert;
use App\Models\IotDevice;
use App\Models\Machine;
use App\Models\MaintenanceOrder;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\RfidTag;
use App\Models\StockEntry;
use App\Models\Warehouse;
use App\Models\Weighing;
use App\Models\WorkCenter;
use App\Services\ApsService;
use App\Services\ConfiguratorService;
use App\Services\DocumentService;
use App\Services\IotService;
use App\Services\ProductionService;
use App\Services\StockService;
use App\Services\WeighService;
use App\Support\Rumus;
use App\Support\Tenant;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\ErpTestCase;

/** Konfigurator, jadwal otomatis, alat tersambung, RFID, dan timbangan. */
class ProduksiTest extends ErpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setTenant($this->company);
    }

    protected function brg(string $sku, float $qty = 0, float $cost = 0): Product
    {
        $p = $this->product(['sku' => $sku, 'name' => $sku, 'cost' => $cost]);
        $qty > 0 && $this->stock($p, $qty, $cost);

        return $p->refresh();
    }

    protected function pusat(string $code, array $more = []): WorkCenter
    {
        return WorkCenter::create(['code' => $code, 'name' => 'Pusat '.$code, 'cost_per_hour' => 60000, 'overhead_per_hour' => 0] + $more);
    }

    protected function perintah(string $name, array $ops, array $more = []): ProductionOrder
    {
        $p = Product::create(['sku' => $name, 'name' => $name, 'type' => 'stok', 'is_manufactured' => true]);
        $bom = Bom::create(['product_id' => $p->id, 'qty' => 1]);
        foreach ($ops as $i => [$wc, $min]) {
            $bom->operations()->create(['work_center_id' => $wc->id, 'name' => 'Tahap '.($i + 1), 'sequence' => $i + 1, 'minutes' => $min]);
        }

        return ProductionService::create(['product_id' => $p->id, 'bom_id' => $bom->id, 'qty' => 1] + $more);
    }

    public function test_rumus_aman(): void
    {
        $v = ['panjang' => 200, 'lebar' => 80, 'bahan' => 'Jati', 'laci' => true];
        $this->assertSame(400000.0, Rumus::hitung('panjang * lebar / 10000 * 250000', $v));
        $this->assertSame(14.0, Rumus::hitung('2 + 3 * 4'));
        $this->assertSame(20.0, Rumus::hitung('(2 + 3) * 4'));
        $this->assertSame(2.0, Rumus::hitung("jika(bahan = 'jati' dan panjang >= 200, 2, 1)", $v));
        $this->assertTrue(Rumus::benar('bukan (lebar > 100) dan laci', $v));
        $this->assertSame(3.0, Rumus::hitung('naik(2.1)'));
        $this->assertSame(-8.0, Rumus::hitung('-2 ^ 3'));
        foreach (['1 / 0', 'system("ls")', 'x + 1', '(1 + 2', '1 2', '', '$a', str_repeat('(', 200).'1'] as $bad) {
            try {
                Rumus::hitung($bad);
                $this->fail("Rumus $bad seharusnya ditolak.");
            } catch (BizException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_konfigurator_dari_pilihan_sampai_perintah_produksi(): void
    {
        $wc = $this->pusat('KAYU');
        $meja = $this->brg('MEJA');
        $papan = $this->brg('PAPAN', 0, 200000);
        $kaca = $this->brg('KACA', 0, 150000);
        $data = ConfiguratorService::check([
            'questions' => [['kode' => 'Panjang', 'tanya' => 'Panjang (cm)', 'jenis' => 'angka', 'min' => 100, 'maks' => 240, 'awal' => 160], ['kode' => 'bahan', 'tanya' => 'Bahan', 'jenis' => 'pilihan'], ['kode' => 'laci', 'tanya' => 'Laci', 'jenis' => 'ya']],
            'options' => [['kode' => 'bahan', 'nama' => 'Jati', 'harga' => 500000], ['kode' => 'bahan', 'nama' => 'Kaca', 'harga' => 250000], ['kode' => 'laci', 'nama' => 'Laci', 'harga' => 300000]],
            'rules' => [['bila' => "bahan = 'kaca' dan panjang > 180", 'pesan' => 'Kaca paling panjang 180 cm.']],
            'price_formula' => 'harga_dasar + harga_pilihan + panjang * 5000',
            'components' => [['product_id' => $papan->id, 'jumlah' => 'panjang / 100', 'bila' => "bahan = 'jati'"], ['product_id' => $kaca->id, 'jumlah' => '1', 'bila' => "bahan = 'kaca'"]],
            'operations' => [['nama' => 'Rakit', 'work_center_id' => $wc->id, 'menit' => '60 + jika(laci, 30, 0)']],
        ]);
        $c = Configurator::create(['name' => 'Meja kerja', 'product_id' => $meja->id, 'base_price' => 1000000] + $data);
        $this->assertSame(['panjang' => 160.0, 'bahan' => 'Jati', 'laci' => false], ConfiguratorService::defaults($c));
        $r = ConfiguratorService::evaluate($c, ['panjang' => 200, 'bahan' => 'Jati', 'laci' => true]);
        $this->assertSame([], $r['galat']);
        $this->assertEquals(2800000, $r['harga']);
        $this->assertEquals(400000 + 90000, $r['biaya']);
        $this->assertSame(['Kaca paling panjang 180 cm.'], ConfiguratorService::evaluate($c, ['panjang' => 200, 'bahan' => 'Kaca'])['galat']);
        $this->assertNotEmpty(ConfiguratorService::evaluate($c, ['panjang' => 500, 'bahan' => 'Emas'])['galat']);

        Livewire::test(Konfigurator::class)->set('jawab.panjang', 200)->set('jawab.laci', true)->set('jumlah', '2')->set('pelanggan', (string) $this->customer()->id)->call('tawarkan')->assertRedirect();
        $x = Configuration::sole();
        $this->assertEquals(5600000, $x->document->subtotal);
        $this->assertSame('penawaran', $x->document->type);
        ConfiguratorService::produce($x);
        $o = $x->refresh()->productionOrder;
        $this->assertEquals(2, $o->qty);
        $this->assertEquals(4, $o->productionMaterials()->sole()->qty_required);
        $this->assertEquals(180, $o->productionOperations()->sole()->planned_minutes);
        $this->assertThrows(fn () => ConfiguratorService::produce($x), BizException::class);
        $this->assertThrows(fn () => ConfiguratorService::check(['questions' => [['kode' => 'a', 'tanya' => 'A', 'jenis' => 'angka']], 'price_formula' => 'a * zzz']), ValidationException::class);
    }

    public function test_jadwal_otomatis_tidak_menumpuk_dan_mengejar_tenggat(): void
    {
        Carbon::setTestNow('2026-03-02 08:00:00');
        $a = $this->pusat('A');
        $b = $this->pusat('B');
        $lama = $this->perintah('Lama', [[$a, 420], [$b, 60]], ['due_date' => '2026-03-06']);
        $segera = $this->perintah('Segera', [[$a, 120], [$b, 60]], ['due_date' => '2026-03-02']);
        $p = (new ApsService)->plan('terbaik');
        $this->assertSame(0, $p['angka']['telat']);
        $rows = collect($p['tahap'])->groupBy(fn ($t) => $t['wc'].'-'.$t['mesin']);
        foreach ($rows as $g) {
            $g = $g->sortBy('mulai')->values();
            for ($i = 1; $i < $g->count(); $i++) {
                $this->assertGreaterThanOrEqual($g[$i - 1]['selesai'], $g[$i]['mulai'], 'Dua pekerjaan memakai mesin yang sama.');
            }
        }
        $t = collect($p['tahap'])->keyBy(fn ($t) => $t['nomor'].$t['nama']);
        $this->assertSame('2026-03-02 08:00', $t[$segera->number.'Tahap 1']['mulai']->format('Y-m-d H:i'));
        // 6 jam tersisa hari ini, 1 jam lagi besok pagi.
        $this->assertSame('2026-03-03 09:00', $t[$lama->number.'Tahap 1']['selesai']->format('Y-m-d H:i'));

        // Tambah mesin mempercepat, tanpa mengubah data.
        $cepat = (new ApsService(null, [$a->id => ['mesin' => 2, 'jam' => '']]))->plan('terbaik');
        $this->assertLessThan($p['angka']['selesai'], $cepat['angka']['selesai']);
        $this->assertEquals(1, $a->refresh()->slots);

        ApsService::apply('terbaik');
        $op = $segera->productionOperations()->orderBy('sequence')->first();
        $this->assertSame('08:00', $op->starts_at->format('H:i'));

        // Perawatan mesin menutup hari itu.
        $m = Machine::create(['code' => 'M1', 'name' => 'Mesin', 'work_center_id' => $a->id]);
        MaintenanceOrder::create(['machine_id' => $m->id, 'date' => '2026-03-02', 'status' => 'dijadwalkan', 'kind' => 'preventif']);
        $this->assertSame('2026-03-03', collect((new ApsService)->plan('terbaik')['tahap'])->where('wc', $a->id)->min('mulai')->format('Y-m-d'));
    }

    public function test_jadwal_menunggu_bahan_yang_dipesan(): void
    {
        Carbon::setTestNow('2026-03-02 08:00:00');
        $a = $this->pusat('A');
        $bahan = $this->brg('BAHAN', 0, 1000);
        $o = $this->perintah('Barang', [[$a, 60]]);
        $o->productionMaterials()->create(['product_id' => $bahan->id, 'qty_required' => 5]);
        $this->assertSame([$bahan->name], (new ApsService)->plan('tenggat')['perintah'][0]['kurang']);
        $po = DocumentService::create('pesanan_beli', ['partner_id' => $this->vendor()->id, 'date' => '2026-03-02', 'due_date' => '2026-03-05'], [['product_id' => $bahan->id, 'qty' => 5, 'price' => 1000, 'discount' => 0]]);
        DocumentService::submit($po);
        $r = (new ApsService)->plan('tenggat')['perintah'][0];
        $this->assertSame([], $r['kurang']);
        $this->assertSame('2026-03-05', $r['mulai']->format('Y-m-d'));
    }

    public function test_alat_mengirim_data_dan_peringatan(): void
    {
        $wc = $this->pusat('A');
        $m = Machine::create(['code' => 'M1', 'name' => 'Oven', 'work_center_id' => $wc->id]);
        $d = IotDevice::create(['code' => 'OVN', 'name' => 'Oven 1', 'kind' => 'mesin', 'machine_id' => $m->id, 'limits' => [['ukuran' => 'suhu', 'min' => null, 'maks' => 200, 'tindakan' => 'perawatan']]]);
        $o = $this->perintah('Roti', [[$wc, 60]], ['planned_start' => now()]);
        ProductionService::start($o);
        $op = $o->productionOperations()->sole();
        $op->update(['status' => 'dikerjakan', 'started_at' => now()]);
        $this->app['auth']->forgetGuards();
        $kirim = fn (array $in, ?string $key = null) => $this->withToken($key ?? $d->token)->postJson('/api/alat', $in);
        $kirim(['data' => ['suhu' => 180]], str_repeat('x', 40))->assertUnauthorized();
        $kirim(['data' => ['suhu' => 180, 'hitung' => 3, 'status' => 'jalan']])->assertOk()->assertJson(['diterima' => 3, 'peringatan' => 0]);
        $kirim(['data' => ['suhu' => 215.5]])->assertJson(['peringatan' => 1]);
        $kirim(['data' => ['suhu' => 220]])->assertJson(['peringatan' => 0]);
        Tenant::set($this->company);
        $this->assertEquals(3, $op->refresh()->qty_good);
        $this->assertSame(1, IotAlert::count());
        $this->assertSame('perbaikan', IotAlert::sole()->maintenanceOrder->kind);
        $this->travel(10)->minutes();
        $kirim(['data' => ['status' => 'henti']]);
        $this->travel(15)->minutes();
        $kirim(['data' => ['status' => 'jalan']]);
        Tenant::set($this->company);
        $this->assertEquals(15, $op->refresh()->downtime_minutes);
        $this->actingAs($this->owner);
        Livewire::test(PabrikLangsung::class)->assertSee('Oven 1')->assertSee('Berjalan');
        $d->update(['is_active' => false]);
        $kirim(['data' => ['suhu' => 1]])->assertUnauthorized();
        $this->travel(100)->days();
        $this->assertGreaterThan(0, IotService::prune());
    }

    public function test_rfid_gerbang_dan_hitung(): void
    {
        $p = $this->brg('KRT', 10, 5000);
        $asal = Warehouse::value('id');
        $toko = Warehouse::create(['code' => 'TK', 'name' => 'Toko']);
        foreach (['E2801170000002001', 'E2801170000002002'] as $e) {
            RfidTag::create(['epc' => $e, 'product_id' => $p->id, 'qty' => 5, 'warehouse_id' => $asal]);
        }
        $g = IotDevice::create(['code' => 'GTE', 'name' => 'Gerbang toko', 'kind' => 'rfid', 'mode' => 'gerbang', 'warehouse_id' => $toko->id]);
        // Terbaca berkali-kali tetap satu perpindahan.
        $this->withToken($g->token)->postJson('/api/alat', ['epc' => ['e2801170000002001', 'E2801170000002001', 'AAAA']])->assertOk()->assertJson(['dikenal' => 1, 'asing' => 1, 'pindah' => 1]);
        $this->withToken($g->token)->postJson('/api/alat', ['epc' => ['E2801170000002001']])->assertJson(['pindah' => 0]);
        Tenant::set($this->company);
        $e = StockEntry::where('type', 'transfer')->sole();
        $this->assertEquals(5, $e->lines()->sole()->qty);
        $this->assertEquals(10, StockService::onHand($p->id, $asal), 'Stok tidak boleh berubah sebelum draf diproses.');
        StockService::postEntry($e);
        $this->assertEquals(5, StockService::onHand($p->id, $toko->id));

        Livewire::test(HitungRfid::class)->set('gudang', (string) $asal)->set('kode', 'AAAA')->assertSee('KRT')->call('opname');
        $o = StockEntry::where('type', 'opname')->sole();
        $this->assertSame([5.0, 0.0], [(float) $o->lines()->sole()->system_qty, (float) $o->lines()->sole()->qty]);
    }

    public function test_timbang_barang_dan_kendaraan(): void
    {
        $this->assertSame(['berat' => 12.34, 'satuan' => 'kg', 'stabil' => true], IotService::weight('ST,GS,+0012.34kg'));
        $this->assertSame(['berat' => 3.5, 'satuan' => 'g', 'stabil' => false], IotService::weight('US,NT,   3,5 g'));
        $this->assertNull(IotService::weight('ERR'));
        $p = $this->brg('SWT');
        $d = IotDevice::create(['code' => 'TMB', 'name' => 'Jembatan timbang', 'kind' => 'timbangan']);
        $this->withToken($d->token)->postJson('/api/alat', ['baris' => 'ST,GS,+8250.0kg'])->assertOk();
        Tenant::set($this->company);
        $t = Livewire::test(Timbang::class)->set('cara', 'kendaraan')->set('alat', (string) $d->id)->call('bacaAlat')->assertSet('berat', '8250')
            ->set('isi.polisi', 'b 1234 xy')->set('isi.produk', (string) $p->id)->call('simpan');
        $w = Weighing::sole();
        $this->assertSame(['B 1234 XY', 'menunggu'], [$w->vehicle_plate, $w->status]);
        $t->set('berat', '3150')->call('kedua', $w->id);
        $this->assertEquals([8250, 3150, 5100], [$w->refresh()->gross, $w->tare, $w->net]);
        $this->get(route('cetak.timbang', $w))->assertOk()->assertSee('5.100')->assertSee('Vibetool.Id');
        $this->assertThrows(fn () => WeighService::second($w, 1), BizException::class);
        $this->assertThrows(fn () => WeighService::once([], 5, 6), BizException::class);
    }
}
