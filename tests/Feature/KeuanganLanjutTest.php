<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Models\AccessLog;
use App\Models\Account;
use App\Models\AccountingBook;
use App\Models\Asset;
use App\Models\BankConnection;
use App\Models\BankStatement;
use App\Models\CustomsDocument;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\PaymentBatch;
use App\Models\RevenueContract;
use App\Models\Role;
use App\Models\StockEntry;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\BankSnapService;
use App\Services\BookService;
use App\Services\CustomsService;
use App\Services\DocumentService;
use App\Services\FinancialReports;
use App\Services\Ledger;
use App\Services\PaymentBatchService;
use App\Services\PaymentService;
use App\Services\RevenueService;
use App\Services\StockService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\ErpTestCase;

/** API bank dan pembayaran massal, beberapa standar akuntansi, pendapatan kontrak, dan kawasan berikat. */
class KeuanganLanjutTest extends ErpTestCase
{
    protected const SANDI = 'rahasia-sekali';

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setTenant($this->company);
        $this->owner->update(['password' => Hash::make(self::SANDI)]);
    }

    protected function bendahara(): User
    {
        $u = User::factory()->create(['is_active' => true, 'password' => Hash::make(self::SANDI)]);
        $this->company->users()->attach($u->id, ['role_id' => Role::where('name', 'Keuangan')->value('id')]);

        return $u;
    }

    protected function sambungan(array $more = []): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);

        return [BankConnection::create($more + ['account_id' => Ledger::account('bank')->id, 'bank' => 'bca', 'environment' => 'uji', 'client_id' => 'klien-1', 'client_secret' => 'rahasia', 'private_key' => $pem, 'partner_id' => 'KBBABCINDO', 'source_number' => '1234567890']), openssl_pkey_get_details($key)['key']];
    }

    protected function daftar(BankConnection $c, array $amounts, array $rek = []): PaymentBatch
    {
        $b = PaymentBatch::create(['date' => now(), 'account_id' => $c->account_id, 'bank_connection_id' => $c->id, 'user_id' => $this->owner->id]);
        $ids = [];
        foreach ($amounts as $i => $n) {
            $v = $this->vendor($rek[$i] ?? ['name' => 'Pemasok '.$i, 'bank_code' => '014', 'bank_number' => '99900'.$i, 'bank_holder' => 'PT Pemasok '.$i]);
            $ids[] = $this->doc('faktur_beli', $v, [['description' => 'Jasa', 'qty' => 1, 'price' => $n, 'discount' => 0]])->id;
        }
        PaymentBatchService::addBills($b, $ids);
        PaymentBatchService::submit($b->refresh());
        $this->actingAs($this->bendahara());
        PaymentBatchService::approve($b->refresh(), self::SANDI);

        return $b->refresh();
    }

    public function test_persetujuan_dua_orang_dan_kata_sandi(): void
    {
        [$c] = $this->sambungan();
        $b = PaymentBatch::create(['date' => now(), 'account_id' => $c->account_id, 'bank_connection_id' => $c->id, 'user_id' => $this->owner->id]);
        $this->assertThrows(fn () => PaymentBatchService::submit($b), BizException::class);
        $d = $this->doc('faktur_beli', $this->vendor(), [['description' => 'Jasa', 'qty' => 1, 'price' => 500000, 'discount' => 0]]);
        PaymentBatchService::addBills($b, [$d->id]);
        $this->assertThrows(fn () => PaymentBatchService::submit($b->refresh()), BizException::class, 'CV Pemasok belum punya kode bank atau nomor rekening.');
        PaymentBatchService::fixAccount($b, $b->items()->value('id'), ['bank_code' => '008', 'bank_number' => '123-456', 'bank_holder' => 'CV Pemasok']);
        $this->assertSame('123456', $d->partner->refresh()->bank_number);
        PaymentBatchService::submit($b->refresh());
        $this->assertThrows(fn () => PaymentBatchService::approve($b, self::SANDI), BizException::class);
        $this->assertThrows(fn () => PaymentBatchService::send($b), BizException::class, 'Daftar ini belum disetujui.');
        $this->actingAs($this->bendahara());
        $this->assertThrows(fn () => PaymentBatchService::approve($b, 'salah'), BizException::class, 'Kata sandi salah.');
        PaymentBatchService::approve($b, self::SANDI);
        $this->assertSame('disetujui', $b->refresh()->status);
        $this->assertCount(0, PaymentBatchService::bills());
    }

    public function test_transfer_snap_ditandatangani_dan_yang_tidak_pasti_tidak_dikirim_ulang(): void
    {
        [$c, $public] = $this->sambungan();
        $b = $this->daftar($c, [1000000, 2000000, 3000000]);
        $kirim = [];
        Http::fake([
            'sandbox.bca.co.id/openapi/v1.0/access-token/b2b' => function (Request $r) use ($public) {
                $ok = openssl_verify('klien-1|'.$r->header('X-TIMESTAMP')[0], base64_decode($r->header('X-SIGNATURE')[0]), $public, OPENSSL_ALGO_SHA256);
                $this->assertSame(1, $ok, 'Tanda tangan token salah.');

                return Http::response(['responseCode' => '2007300', 'accessToken' => 'tok', 'expiresIn' => '900']);
            },
            'sandbox.bca.co.id/openapi/v1.0/transfer-intrabank' => function (Request $r) use (&$kirim) {
                $sign = BankSnapService::sign('rahasia', 'POST', '/openapi/v1.0/transfer-intrabank', 'tok', $r->body(), $r->header('X-TIMESTAMP')[0]);
                $this->assertSame($sign, $r->header('X-SIGNATURE')[0]);
                $this->assertSame('95051', $r->header('CHANNEL-ID')[0]);
                $kirim[] = $r['partnerReferenceNo'];

                return match ($r['amount']['value']) {
                    '1000000.00' => Http::response(['responseCode' => '2001700', 'responseMessage' => 'Successful', 'referenceNo' => 'BCA1']),
                    '2000000.00' => Http::response(['responseCode' => '4031714', 'responseMessage' => 'Insufficient Funds'], 403),
                    default => Http::response('', 504),
                };
            },
            'sandbox.bca.co.id/openapi/v1.0/transfer/status' => Http::sequence()->push(['responseCode' => '2003600', 'latestTransactionStatus' => '03'])->push(['responseCode' => '2003600', 'latestTransactionStatus' => '00']),
        ]);
        $this->assertSame('1 berhasil, 1 gagal, 1 menunggu.', PaymentBatchService::send($b));
        $this->assertSame(['berhasil', 'gagal', 'periksa'], $b->items()->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, Payment::where('status', 'posted')->count());
        PaymentBatchService::send($b->refresh());
        $this->assertCount(3, $kirim, 'Yang belum pasti tidak boleh dikirim lagi.');
        PaymentBatchService::check($b);
        $this->assertSame('dikirim', $b->refresh()->status);
        PaymentBatchService::check($b);
        $this->assertSame('sebagian', $b->refresh()->status);
        $this->assertSame(2, Payment::where('status', 'posted')->count());
        $this->assertEquals(-4000000, Ledger::balance($c->account_id));
        $this->assertCount(3, array_unique($kirim));
        $new = PaymentBatchService::retry($b);
        $this->assertSame(['draft', 1, null], [$new->refresh()->status, $new->count, $new->approved_by]);
        $this->assertBooksOk();
    }

    public function test_saldo_mutasi_dan_nama_rekening(): void
    {
        [$c] = $this->sambungan();
        Http::fake([
            '*/access-token/b2b' => Http::response(['accessToken' => 'tok', 'expiresIn' => 900]),
            '*/balance-inquiry' => Http::response(['responseCode' => '2001100', 'accountInfos' => [['availableBalance' => ['value' => '7500000.00', 'currency' => 'IDR']]]]),
            '*/bank-statement' => Http::response(['responseCode' => '2001400', 'detailData' => [
                ['amount' => ['value' => '250000.00', 'currency' => 'IDR'], 'transactionDate' => now()->toIso8601String(), 'remark' => 'SETORAN', 'type' => 'CREDIT'],
                ['amount' => ['value' => '250000.00', 'currency' => 'IDR'], 'transactionDate' => now()->toIso8601String(), 'remark' => 'SETORAN', 'type' => 'CREDIT'],
                ['amount' => ['value' => '6500.00', 'currency' => 'IDR'], 'transactionDate' => now()->toIso8601String(), 'remark' => 'BIAYA ADM', 'type' => 'DEBIT'],
            ]]),
            '*/account-inquiry-external' => Http::response(['responseCode' => '2001600', 'beneficiaryAccountName' => 'BUDI SANTOSO']),
        ]);
        $this->assertEquals(7500000, BankSnapService::balance($c));
        $this->assertSame(3, BankSnapService::pull($c)['baru']);
        $this->assertSame(0, BankSnapService::pull($c->refresh())['baru']);
        $this->assertEquals(493500, BankStatement::sum('amount'));
        $this->assertSame('BUDI SANTOSO', BankSnapService::holder($c, '008', '1'));
        $this->assertTrue(PaymentBatchService::similar('PT MAJU JAYA ABADI', 'Maju Jaya'));
        $this->assertFalse(PaymentBatchService::similar('BUDI SANTOSO', 'Andi Wijaya'));
        $this->assertSame(['014', '451', '008', null], array_map([BankSnapService::class, 'code'], ['Bank BCA', 'Bank Syariah Indonesia', 'PT Bank Mandiri', 'Koperasi']));
        $this->assertArrayNotHasKey('client_secret', $c->refresh()->toArray());
        $this->assertStringNotContainsString('rahasia', (string) DB::table('bank_connections')->value('client_secret'));
    }

    public function test_dibayar_lewat_berkas_dan_yang_sudah_lunas_dilewati(): void
    {
        [$c] = $this->sambungan();
        $b = $this->daftar($c, [100000, 200000]);
        $b->update(['bank_connection_id' => null]);
        $lunas = $b->items()->orderBy('id')->first()->document;
        PaymentService::settle($lunas, $c->account_id);
        $this->assertSame('1 berhasil, 1 gagal.', PaymentBatchService::markPaid($b->refresh(), now()));
        $this->assertCount(2, PaymentBatchService::rows($b));

        // Salinan lama dari proses lain yang berjalan bersamaan tidak mencatat untuk kedua kalinya.
        $i = $b->items()->where('status', 'berhasil')->first();
        $n = Payment::count();
        $i->is_posted = false;
        PaymentBatchService::post($i);
        $this->assertSame($n, Payment::count());
        $this->assertEquals(-300000, Ledger::balance($c->account_id));
        $this->assertBooksOk();
    }

    public function test_beberapa_standar_dari_satu_pencatatan(): void
    {
        Carbon::setTestNow('2026-06-15');
        $a = Asset::create(['code' => 'M1', 'name' => 'Mesin', 'category' => 'Mesin', 'acquired_at' => '2026-01-10', 'cost' => 48000000, 'life_months' => 48, 'tax_group' => 'kel2']);
        Ledger::post(['date' => '2026-01-10'], [['aset_tetap', 48000000, 0], ['modal', 0, 48000000]]);
        AccountingService::depreciate('2026-05');
        $this->assertEquals(5000000, $a->refresh()->accumulated);
        BookService::defaults();
        $fiskal = AccountingBook::where('standard', 'fiskal')->sole();
        $this->assertSame(5, BookService::sync($fiskal, '2026-05'));
        $this->assertSame(0, BookService::sync($fiskal, '2026-05'), 'Menghitung ulang tidak boleh menggandakan.');
        // Pajak 8 tahun: 500.000 sebulan, buku utama 1.000.000.
        $this->assertEquals(-5000000, FinancialReports::income('2026-01-01', '2026-05-31')['laba_bersih']);
        $this->assertEquals(-2500000, FinancialReports::income('2026-01-01', '2026-05-31', ['book_id' => $fiskal->id])['laba_bersih']);
        $bs = FinancialReports::balanceSheet('2026-05-31', ['book_id' => $fiskal->id]);
        $this->assertTrue($bs['seimbang']);
        $this->assertEquals(45500000, $bs['jumlah']['aset']);

        // PSAK 116: sewa 12 bulan, 1 juta di muka tiap bulan, bunga 12%.
        $l = Lease::create(['name' => 'Ruko', 'starts_at' => '2026-01-01', 'months' => 12, 'payment' => 1000000, 'rate' => 12]);
        $p = BookService::lease($l);
        $this->assertEqualsWithDelta(11367628.25, $p['awal'], 0.01);
        $this->assertEquals(0, end($p['baris'])['sisa']);
        foreach (range(1, 5) as $m) {
            Ledger::post(['date' => "2026-0$m-01"], [['beban_sewa', 1000000, 0], ['kas', 0, 1000000]]);
        }
        $psak = AccountingBook::where('standard', 'psak')->sole();
        $this->doc('faktur_jual', $this->customer(), [['description' => 'Jasa', 'qty' => 1, 'price' => 10000000, 'discount' => 0]], ['date' => '2026-01-05', 'due_date' => '2026-01-20']);
        BookService::sync($psak, '2026-05');
        $bs = FinancialReports::balanceSheet('2026-05-31', ['book_id' => $psak->id]);
        $this->assertTrue($bs['seimbang']);
        $nilai = collect($bs['bagian'])->flatten(1)->pluck('nilai', 'kode');
        $this->assertEqualsWithDelta($p['baris'][5]['sisa'], $nilai['2402'], 0.01);
        $this->assertEquals(-5000000, $nilai['1204'], 'Lewat lebih dari 90 hari dicadangkan separuh.');
        $sewa = collect(FinancialReports::income('2026-01-01', '2026-05-31', ['book_id' => $psak->id])['bagian']['beban'])->firstWhere('kode', '6203');
        $this->assertNull($sewa, 'Beban sewa diganti penyusutan dan bunga.');
        $this->assertCount(5, BookService::compare('2026-01-01', '2026-05-31'));
        $sebelum = FinancialReports::income('2026-01-01', '2026-05-31', ['book_id' => $psak->id])['laba_bersih'];
        BookService::rebuild($psak->refresh());
        $this->assertEquals($sebelum, FinancialReports::income('2026-01-01', '2026-05-31', ['book_id' => $psak->id])['laba_bersih']);

        // Aset dijual: selisih buku fiskal berbalik menjadi laba pelepasan.
        Carbon::setTestNow('2026-07-02');
        AccountingService::depreciate('2026-06');
        AccountingService::dispose($a->refresh(), '2026-06-30', 40000000, Ledger::account('kas')->id);
        BookService::sync($fiskal->refresh(), '2026-06');
        $this->assertTrue(FinancialReports::balanceSheet('2026-06-30', ['book_id' => $fiskal->id])['seimbang']);
        $this->assertEquals(-8000000 + 10000000, FinancialReports::income('2026-01-01', '2026-06-30', ['book_id' => $fiskal->id])['laba_bersih'] + 5000000, 'Laba total sama di semua buku setelah aset dilepas.');
    }

    public function test_rekonsiliasi_fiskal_dan_pajak_tangguhan(): void
    {
        Carbon::setTestNow('2026-12-31');
        $jamuan = Account::where('code', '6206')->sole();
        $jamuan->update(['tax_rule' => 'tidak_diakui']);
        Ledger::post(['date' => '2026-03-01'], [['kas', 1000000000, 0], ['penjualan', 0, 1000000000]]);
        Ledger::post(['date' => '2026-04-01'], [[$jamuan->id, 100000000, 0], ['kas', 0, 100000000]]);
        $f = BookService::fiscal(2026);
        $this->assertEquals([900000000, 1000000000, 1000000000, 110000000], [$f['sebelum_pajak'], $f['laba_fiskal'], $f['pkp'], $f['pph']]);
        Asset::create(['code' => 'M1', 'name' => 'Mesin', 'acquired_at' => '2026-01-10', 'cost' => 96000000, 'life_months' => 48, 'tax_group' => 'kel2']);
        AccountingService::depreciate('2026-12');
        BookService::defaults();
        BookService::sync(AccountingBook::where('standard', 'fiskal')->sole(), '2026-12');
        $f = BookService::fiscal(2026);
        $this->assertEquals([12000000, 988000000, 2640000], [$f['beda_waktu'], $f['laba_fiskal'], $f['tangguhan']]);
        BookService::postTax(2026);
        $this->assertEquals(2640000, $this->saldo('pajak_tangguhan'));
        $this->assertEquals(-$f['pph'], $this->saldo('hutang_pph_badan'));
        $this->assertEquals($f['sebelum_pajak'], BookService::fiscal(2026)['sebelum_pajak'], 'Beban pajak tidak ikut mengurangi laba sebelum pajak.');
        $this->assertThrows(fn () => BookService::postTax(2026), BizException::class);
        $this->assertBooksOk();
    }

    public function test_pendapatan_kontrak_diakui_menurut_janji(): void
    {
        Carbon::setTestNow('2026-01-15');
        $p = $this->customer();
        $so = $this->doc('pesanan_jual', $p, [['description' => 'Paket mesin dan perawatan', 'qty' => 1, 'price' => 120000000, 'discount' => 0]]);
        $c = RevenueContract::create(['name' => 'Mesin dan perawatan', 'partner_id' => $p->id, 'document_id' => $so->id, 'date' => '2026-01-15', 'price' => 120000000]);
        $mesin = $c->obligations()->create(['name' => 'Mesin', 'standalone_price' => 100000000, 'method' => 'sekaligus']);
        $rawat = $c->obligations()->create(['name' => 'Perawatan setahun', 'standalone_price' => 50000000, 'method' => 'garis_lurus', 'starts_at' => '2026-02-01', 'ends_at' => '2027-01-31']);
        RevenueService::activate($c);
        $this->assertEquals([80000000, 40000000], [$mesin->refresh()->allocated, $rawat->refresh()->allocated]);

        RevenueService::satisfy($c, $mesin->id, '2026-01-20');
        $this->assertEquals([80000000, 80000000, 0], [$c->refresh()->recognized, $c->asset, $c->liability]);
        $inv = DocumentService::submit(DocumentService::convert($so, 'faktur_jual'));
        $this->assertEquals([0, 40000000], [$c->refresh()->asset, $c->liability]);
        $this->assertEquals(-80000000, $this->saldo('pendapatan_jasa') + $this->saldo('penjualan'), 'Faktur tidak boleh langsung menjadi pendapatan.');
        $this->assertEquals(-40000000, $this->saldo('liabilitas_kontrak'));

        Carbon::setTestNow('2026-04-01 08:00');
        $this->assertSame(2, RevenueService::due());
        $this->assertSame(0, RevenueService::due());
        $this->assertEqualsWithDelta(40000000 * 59 / 365, $rawat->refresh()->recognized, 0.01);
        $this->assertEqualsWithDelta(40000000, array_sum(RevenueService::plan($c->refresh())), 0.05);

        // Harga turun: bagian mesin yang sudah diserahkan dikoreksi saat itu juga.
        RevenueService::modify($c, 90000000, 0, '2026-04-01');
        $this->assertEquals(60000000, $mesin->refresh()->recognized);
        RevenueService::modify($c->refresh(), 120000000, 0, '2026-04-01');

        // Faktur batal: kontrak kembali menjadi aset.
        DocumentService::cancel($inv->refresh());
        $c->refresh();
        $this->assertEquals(0, $c->billed);
        $this->assertEqualsWithDelta($c->recognized, $c->asset, 0.01);
        $this->assertEqualsWithDelta($c->asset, $this->saldo('aset_kontrak'), 0.01);
        $this->assertEqualsWithDelta(0, $this->saldo('liabilitas_kontrak'), 0.01);
        $this->assertBooksOk();
    }

    public function test_kemajuan_pekerjaan(): void
    {
        $c = RevenueContract::create(['name' => 'Bangun gudang', 'partner_id' => $this->customer()->id, 'date' => now(), 'price' => 100000000]);
        $o = $c->obligations()->create(['name' => 'Gudang', 'standalone_price' => 1, 'method' => 'progres']);
        RevenueService::activate($c);
        $this->assertEquals(30000000, RevenueService::progress($c, $o->id, 30, now()));
        $this->assertEquals(70000000, RevenueService::progress($c->refresh(), $o->id, 100, now()));
        $this->assertSame('aktif', $c->refresh()->status, 'Belum ditagih, jadi belum selesai.');
        $this->assertThrows(fn () => RevenueService::satisfy($c, $o->id, now()), BizException::class);
    }

    public function test_kawasan_berikat(): void
    {
        $kain = $this->product(['sku' => 'KAIN', 'name' => 'Kain katun', 'hs_code' => '5208.11']);
        $baju = $this->product(['sku' => 'BAJU', 'name' => 'Kemeja', 'is_manufactured' => true]);
        $gr = $this->doc('penerimaan', $this->vendor(), [['product_id' => $kain->id, 'qty' => 100, 'price' => 20000, 'discount' => 0]]);
        $hari = [now()->startOfMonth()->format('Y-m-d'), now()->endOfMonth()->format('Y-m-d')];
        $this->assertCount(1, CustomsService::missing(...$hari));
        $data = CustomsService::complete(['direction' => 'masuk', 'doc_type' => 'BC 2.3', 'registration_number' => '000123', 'registration_date' => now()->format('Y-m-d'), 'document_id' => $gr->id]);
        $c = CustomsDocument::create($data);
        CustomsService::fill($c);
        $this->assertEquals([100, 2000000, '5208.11'], [$c->lines()->sole()->qty, $c->lines()->sole()->value, $c->lines()->sole()->hs_code]);
        $this->assertSame($gr->number, $c->proof_number);
        CustomsService::finish($c);
        $this->assertCount(1, CustomsService::byDocument('masuk', ...$hari));
        $this->assertCount(0, CustomsService::missing(...$hari));
        $dua = CustomsDocument::create($data);
        CustomsService::fill($dua);
        $this->assertThrows(fn () => CustomsService::finish($dua), BizException::class);

        $e = StockEntry::create(['type' => 'opname', 'date' => now(), 'warehouse_id' => $gr->warehouse_id]);
        $e->lines()->create(['product_id' => $kain->id, 'qty' => 97]);
        StockService::postEntry($e);
        $r = CustomsService::mutation('bahan_baku', ...$hari)[0];
        $this->assertEquals([0, 100, 0, -3, 97, 97, -3, 'Kurang'], [$r['awal'], $r['masuk'], $r['keluar'], $r['sesuai'], $r['akhir'], $r['opname'], $r['selisih'], $r['ket']]);
        $this->assertSame([], CustomsService::mutation('hasil_produksi', ...$hari));

        // Petugas hanya melihat modul pabean, dan kunjungannya tercatat.
        $petugas = User::factory()->create(['is_active' => true]);
        $this->company->users()->attach($petugas->id, ['role_id' => Role::where('name', 'Petugas Bea Cukai')->value('id')]);
        $this->actingAs($petugas);
        $base = '/app/'.$this->company->slug;
        $this->get("$base/pemasukan-pabean")->assertOk()->assertSee('000123')->assertSee('Kain katun');
        $this->get("$base/mutasi-barang")->assertOk()->assertSee('97');
        $this->get("$base/laba-rugi")->assertForbidden();
        $this->get("$base/dokumen-pabean/baru")->assertForbidden();
        $this->assertSame(2, AccessLog::where('user_id', $petugas->id)->count());
    }
}
