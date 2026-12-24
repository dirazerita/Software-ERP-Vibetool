<?php

namespace Tests\Feature;

use App\Erp\Importer;
use App\Exceptions\BizException;
use App\Filament\Pages\Akuntansi\Konsolidasi;
use App\Filament\Resources\Persediaan\ProductResource;
use App\Livewire\Catatan;
use App\Models\CashTransaction;
use App\Models\Document;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\CompanySetup;
use App\Services\DocumentService;
use App\Services\HrService;
use App\Services\Ledger;
use App\Services\MarketplaceService;
use App\Services\PaymentService;
use App\Services\StockService;
use App\Support\Perm;
use App\Support\Tenant;
use Closure;
use Livewire\Livewire;
use Tests\ErpTestCase;

/** Celah yang pernah ditemukan saat pemeriksaan kode. Tiap tes menjaga satu perbaikan. */
class CelahTest extends ErpTestCase
{
    protected function ditolak(Closure $do): void
    {
        try {
            $do();
        } catch (BizException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('Seharusnya ditolak.');
    }

    /** Nilai stok di kartu barang harus sama dengan buku besar. */
    protected function cocok(): void
    {
        $this->assertEqualsWithDelta((float) Product::where('type', 'stok')->sum('stock_value'), $this->saldo('persediaan'), 0.01);
        $this->assertBooksOk();
    }

    protected function peran(array $hak): User
    {
        $u = User::factory()->create(['is_active' => true]);
        Tenant::require()->users()->attach($u->id, ['role_id' => Role::create(['name' => 'Uji '.$u->id, 'permissions' => $hak])->id]);
        $this->actingAs($u);
        Perm::flush();

        return $u;
    }

    public function test_dua_permintaan_bersamaan_hanya_diproses_sekali(): void
    {
        $p = $this->product();
        $e = StockEntry::create(['type' => 'masuk', 'date' => now(), 'warehouse_id' => StockService::defaultWarehouse()]);
        $e->lines()->create(['product_id' => $p->id, 'qty' => 5, 'unit_cost' => 100]);
        [$a, $b] = [StockEntry::find($e->id), StockEntry::find($e->id)];
        StockService::postEntry($a);
        $this->ditolak(fn () => StockService::postEntry($b));
        $this->assertEquals(5, $p->refresh()->qty_on_hand);

        $t = CashTransaction::create(['type' => 'keluar', 'date' => now(), 'account_id' => $this->cash()->id, 'amount' => 700]);
        $t->lines()->create(['account_id' => Ledger::account('beban_umum')->id, 'amount' => 700]);
        [$a, $b] = [CashTransaction::find($t->id), CashTransaction::find($t->id)];
        PaymentService::postCash($a);
        $this->ditolak(fn () => PaymentService::postCash($b));
        $this->assertEquals(700, $this->saldo('beban_umum'));

        $c = ExpenseClaim::create(['employee_id' => Employee::create(['name' => 'Budi'])->id, 'date' => now(), 'description' => 'Parkir', 'total' => 300]);
        $c->lines()->create(['description' => 'Parkir', 'amount' => 300, 'account_id' => Ledger::account('beban_umum')->id]);
        [$a, $b] = [ExpenseClaim::find($c->id), ExpenseClaim::find($c->id)];
        HrService::approveClaim($a);
        $this->ditolak(fn () => HrService::approveClaim($b));
        [$a, $b] = [ExpenseClaim::find($c->id), ExpenseClaim::find($c->id)];
        HrService::payClaim($a, $this->cash()->id, now());
        $this->ditolak(fn () => HrService::payClaim($b, $this->cash()->id, now()));
        $this->assertEquals(0, $this->saldo('hutang_reimburse'));
        $this->assertBooksOk();
    }

    public function test_pesanan_tidak_bisa_ditagih_dua_kali(): void
    {
        $p = $this->product();
        $this->stock($p, 10, 100);
        $so = $this->doc('pesanan_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 1, 'price' => 1000]]);
        [$a, $b] = [DocumentService::convert($so, 'faktur_jual'), DocumentService::convert($so, 'faktur_jual')];
        DocumentService::submit($a);
        $this->ditolak(fn () => DocumentService::submit($b));
        $this->assertEquals(1000, $this->saldo('piutang'));

        $po = $this->doc('pesanan_beli', $this->vendor(), [['product_id' => $p->id, 'qty' => 2, 'price' => 500]]);
        $gr = DocumentService::submit(DocumentService::convert($po, 'penerimaan'));
        [$a, $b] = [DocumentService::convert($gr, 'faktur_beli'), DocumentService::convert($po->refresh(), 'faktur_beli')];
        DocumentService::submit($a);
        $this->ditolak(fn () => DocumentService::submit($b));
        $this->assertEquals(0, $this->saldo('barang_belum_ditagih'));
        $this->cocok();
    }

    public function test_pembayaran_harus_semata_uang_dan_fakturnya_masih_terbuka(): void
    {
        $c = $this->customer();
        $usd = $this->doc('faktur_jual', $c, [['description' => 'Ekspor', 'qty' => 1, 'price' => 100]], ['currency' => 'USD', 'rate' => 15000]);
        $this->ditolak(fn () => PaymentService::create(['type' => 'terima', 'partner_id' => $c->id, 'account_id' => $this->cash()->id, 'method' => 'transfer', 'amount' => 100], [$usd->id => 100]));
        $this->assertSame('terbuka', $usd->refresh()->status);

        $v = $this->vendor();
        $bill = $this->doc('faktur_beli', $v, [['description' => 'Jasa', 'qty' => 1, 'price' => 1000]]);
        $pay = PaymentService::create(['type' => 'bayar', 'partner_id' => $v->id, 'account_id' => $this->cash()->id, 'method' => 'transfer', 'amount' => 1000], [$bill->id => 1000], false);
        DocumentService::cancel($bill, 'Salah');
        $this->ditolak(fn () => PaymentService::post(Payment::find($pay->id)));
        $this->assertEquals(0, $this->saldo('hutang'));
        $this->assertBooksOk();
    }

    public function test_batal_pembelian_menjaga_nilai_stok(): void
    {
        foreach (['rata' => 500.0, 'fifo' => 1000.0] as $cara => $sisa) {
            $p = $this->product(['valuation' => $cara === 'fifo' ? 'fifo' : 'rata', 'sale_price' => 1000]);
            $this->stock($p, 10, 100);
            $two = $this->stock($p, 10, 200);
            if ($cara === 'fifo') {
                DocumentService::cancel($two);
                $this->assertEquals(1000, $p->refresh()->stock_value);
                $this->cocok();
                $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 10]], ['update_stock' => true]);
            } else {
                $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 10]], ['update_stock' => true]);
                DocumentService::cancel($two);
            }
            $this->assertEquals(0, $p->refresh()->qty_on_hand);
            $this->assertEquals(0, $p->stock_value);
            $this->cocok();
        }
    }

    public function test_uang_muka_dengan_harga_termasuk_pajak(): void
    {
        $so = $this->doc('pesanan_jual', $this->customer(), [['description' => 'Jasa', 'qty' => 1, 'price' => 1110000, 'tax_id' => $this->ppn()->id]], ['tax_inclusive' => true]);
        $this->assertEquals(1110000, $so->total);
        $dp = DocumentService::submit(DocumentService::downPayment($so, 300000));
        $this->assertEquals(333000, $dp->total);
        $inv = DocumentService::submit(DocumentService::convert($so->refresh(), 'faktur_jual'));
        $this->assertEquals(777000, $inv->total);
        $this->assertEquals(-110000, $this->saldo('ppn_keluaran'));
        $this->assertEquals(0, $this->saldo('uang_muka_penjualan'));
        $this->assertBooksOk();
    }

    public function test_uang_muka_tidak_bisa_dibatalkan_atau_dilebihkan(): void
    {
        $so = $this->doc('pesanan_jual', $this->customer(), [['description' => 'Jasa', 'qty' => 1, 'price' => 1000]]);
        $dp = DocumentService::submit(DocumentService::downPayment($so, 300));
        $inv = DocumentService::convert($so->refresh(), 'faktur_jual');
        $inv->update(['dp_applied' => 900]);
        $this->ditolak(fn () => DocumentService::submit($inv->refresh()));
        $inv->update(['dp_applied' => 300]);
        $inv = DocumentService::submit($inv->refresh());
        $this->assertEquals(700, $inv->total);
        $this->ditolak(fn () => DocumentService::cancel($dp));
        DocumentService::cancel($inv);
        DocumentService::cancel($dp);
        $this->assertEquals(0, $this->saldo('uang_muka_penjualan'));
        $this->assertEquals(0, $this->saldo('piutang'));
    }

    public function test_retur_dan_batal_paket(): void
    {
        $isi = $this->product();
        $this->stock($isi, 10, 400);
        $paket = $this->product(['type' => 'paket', 'sale_price' => 2000]);
        $paket->kits()->create(['component_id' => $isi->id, 'qty' => 2]);
        $c = $this->customer();
        $inv = $this->doc('faktur_jual', $c, [['product_id' => $paket->id, 'qty' => 2]], ['update_stock' => true]);
        $this->assertEquals(6, $isi->refresh()->qty_on_hand);
        DocumentService::submit(DocumentService::convert($inv, 'retur_jual', [], [$inv->lines->first()->id => 1]));
        $this->assertEquals(8, $isi->refresh()->qty_on_hand);
        $this->assertEquals(800, $this->saldo('hpp'));
        $this->cocok();

        $lagi = $this->doc('faktur_jual', $c, [['product_id' => $paket->id, 'qty' => 1]], ['update_stock' => true]);
        $this->stock($isi, 6, 900);
        DocumentService::cancel($lagi);
        $this->assertEquals(14, $isi->refresh()->qty_on_hand);
        $this->cocok();
    }

    public function test_barang_yang_sudah_dikirim_tidak_keluar_lagi_lewat_faktur(): void
    {
        $p = $this->product();
        $this->stock($p, 10, 100);
        $so = $this->doc('pesanan_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 3]]);
        DocumentService::submit(DocumentService::convert($so, 'pengiriman'));
        $inv = DocumentService::convert($so->refresh(), 'faktur_jual');
        $inv->update(['update_stock' => true]);
        DocumentService::submit($inv->refresh());
        $this->assertEquals(7, $p->refresh()->qty_on_hand);
        $this->assertSame('selesai', $so->refresh()->status);
        $this->cocok();
    }

    public function test_stok_minus_tetap_cocok_dengan_buku_besar(): void
    {
        Tenant::require()->saveSettings(['stock.allow_negative' => true]);
        foreach (['fifo', 'rata'] as $cara) {
            $p = $this->product(['valuation' => $cara]);
            $c = $this->customer();
            $this->stock($p, 1, 10);
            $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 6]], ['update_stock' => true]);
            $this->cocok();
            $this->stock($p, 10, 12);
            $this->assertEquals(60, $p->refresh()->stock_value);
            $this->cocok();
            $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 5]], ['update_stock' => true]);
            $this->assertEquals(0, $p->refresh()->stock_value);
            $this->cocok();
        }
    }

    public function test_pesanan_marketplace_yang_gagal_bisa_diulang(): void
    {
        $p = $this->product(['sku' => 'MP-1', 'min_price' => 5000]);
        $f = tempnam(sys_get_temp_dir(), 'mp');
        file_put_contents($f, "Order ID,SKU,Quantity,Unit Price\nX1,MP-1,1,1000\n");
        $this->assertCount(1, MarketplaceService::import($f, 'lain')['gagal']);
        $this->assertSame(0, Document::where('type', 'pesanan_jual')->count());
        $p->update(['min_price' => 0]);
        $this->assertSame(1, MarketplaceService::import($f, 'lain')['berhasil']);
        unlink($f);
    }

    public function test_impor_mengikuti_hak_akses(): void
    {
        $p = $this->product(['sku' => 'AMAN', 'sale_price' => 100000]);
        $f = tempnam(sys_get_temp_dir(), 'im');
        file_put_contents($f, "SKU,Nama,Harga jual\nAMAN,Diubah,1\nBARU,Baru,1\n");
        $this->peran(['persediaan.lihat']);
        $this->assertSame(0, Importer::run(ProductResource::class, $f)->success);
        $this->assertEquals(100000, $p->refresh()->sale_price);
        $this->assertFalse(Product::where('sku', 'BARU')->exists());
        unlink($f);
    }

    public function test_konsolidasi_butuh_hak_di_anak_perusahaan(): void
    {
        $owner = auth()->user();
        $anak = CompanySetup::create(['name' => 'Anak', 'parent_id' => Tenant::id()], $owner);
        $this->assertTrue(Konsolidasi::canAccess());
        $u = $this->peran(['akuntansi.*']);
        $kasir = Tenant::run($anak, fn () => Role::where('name', 'Kasir')->value('id'));
        $anak->users()->attach($u->id, ['role_id' => $kasir]);
        $this->assertFalse(Konsolidasi::canAccess());
    }

    public function test_riwayat_gaji_tidak_tampil_tanpa_hak_penggajian(): void
    {
        $e = Employee::create(['name' => 'Rahasia Gaji', 'base_salary' => 5000000]);
        $e->update(['base_salary' => 7654321, 'phone' => '0812999']);
        $buka = fn () => Livewire::test(Catatan::class, ['kelas' => Employee::class, 'nomor' => $e->id, 'modul' => 'sdm'])->set('tab', 'jejak');
        $buka()->assertSee('7654321');
        $this->peran(['sdm.*']);
        $buka()->assertSee('0812999')->assertDontSee('7654321');
    }
}
