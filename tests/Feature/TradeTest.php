<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Models\ApprovalRule;
use App\Models\Budget;
use App\Models\CurrencyRate;
use App\Models\LandedCost;
use App\Models\Lot;
use App\Models\PriceList;
use App\Models\ProductUnit;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockEntry;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\ApprovalService;
use App\Services\DocumentService;
use App\Services\Ledger;
use App\Services\PaymentService;
use App\Services\PriceService;
use App\Services\StockService;
use Tests\ErpTestCase;

class TradeTest extends ErpTestCase
{
    public function test_alur_beli_lengkap(): void
    {
        $p = $this->product();
        $v = $this->vendor();
        $po = $this->doc('pesanan_beli', $v, [['product_id' => $p->id, 'qty' => 10, 'price' => 50000, 'tax_id' => $this->ppn()->id]]);
        $this->assertSame('terbuka', $po->status);
        $this->assertEquals(555000, $po->total);

        // Terima sebagian, sisanya menyusul.
        $first = DocumentService::submit(DocumentService::convert($po, 'penerimaan', [], [$po->lines->first()->id => 4]));
        $this->assertSame('selesai', $first->status);
        $this->assertEquals(4, $p->refresh()->qty_on_hand);
        $second = DocumentService::submit(DocumentService::convert($po->refresh(), 'penerimaan'));
        $this->assertEquals(6, $second->lines->first()->qty);
        $this->assertEquals(-500000, $this->saldo('barang_belum_ditagih'));

        $bill = DocumentService::submit(DocumentService::convert($po->refresh(), 'faktur_beli'));
        $this->assertCount(2, $bill->lines);
        $this->assertEquals(0, $this->saldo('barang_belum_ditagih'));
        $this->assertEquals(-555000, $this->saldo('hutang'));
        $this->assertEquals(55000, $this->saldo('ppn_masukan'));
        $this->assertSame('selesai', $po->refresh()->status);
        $this->assertSame([], $bill->meta['match']);

        PaymentService::settle($bill, $this->cash()->id, 'transfer');
        $this->assertSame('selesai', $bill->refresh()->status);
        $this->assertEquals(0, $this->saldo('hutang'));
        $this->assertBooksOk();
    }

    public function test_alur_jual_lengkap_dengan_uang_muka(): void
    {
        $p = $this->product(['sale_price' => 100000, 'tax_id' => $this->ppn()->id]);
        $this->stock($p, 20, 60000);
        $c = $this->customer(['term_days' => 30]);
        $quote = $this->doc('penawaran', $c, [['product_id' => $p->id, 'qty' => 10]]);
        $so = DocumentService::submit(DocumentService::convert($quote, 'pesanan_jual'));
        $this->assertSame('selesai', $quote->refresh()->status);
        $this->assertEquals(1110000, $so->total);

        $dp = DocumentService::submit(DocumentService::downPayment($so, 300000));
        $this->assertEquals(333000, $dp->total);
        PaymentService::settle($dp, $this->cash()->id);
        $this->assertEquals(-300000, $this->saldo('uang_muka_penjualan'));

        $sj = DocumentService::submit(DocumentService::convert($so->refresh(), 'pengiriman'));
        $this->assertEquals(600000, $this->saldo('hpp'));
        $inv = DocumentService::submit(DocumentService::convert($sj, 'faktur_jual'));
        $this->assertEquals(300000, $inv->dp_applied);
        $this->assertEquals(77000, $inv->tax_total);
        $this->assertEquals(777000, $inv->total);
        $this->assertEquals(0, $this->saldo('uang_muka_penjualan'));
        $this->assertEquals(-1000000, $this->saldo('penjualan'));
        $this->assertEquals(-110000, $this->saldo('ppn_keluaran'));
        $this->assertSame('selesai', $so->refresh()->status);
        $this->assertSame(now()->addDays(30)->format('Y-m-d'), $inv->due_date->format('Y-m-d'));
        $this->assertBooksOk();
    }

    public function test_retur_jual_memotong_faktur_dan_mengembalikan_hpp(): void
    {
        $p = $this->product();
        $this->stock($p, 5, 40000);
        $inv = $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 3]], ['update_stock' => true]);
        $this->assertEquals(120000, $this->saldo('hpp'));
        $ret = DocumentService::submit(DocumentService::convert($inv, 'retur_jual', [], [$inv->lines->first()->id => 1]));
        $this->assertEquals(80000, $this->saldo('hpp'));
        $this->assertEquals(100000, $inv->refresh()->paid);
        $this->assertEquals(200000, $inv->total - $inv->paid);
        $this->assertEquals(3, $p->refresh()->qty_on_hand);
        $this->assertBooksOk();
        $this->expectException(BizException::class);
        $again = DocumentService::convert($inv, 'retur_jual', [], [$inv->lines->first()->id => 1]);
        $again->lines()->update(['qty' => 5]);
        DocumentService::submit($again);
    }

    public function test_batal_faktur_mengembalikan_semuanya(): void
    {
        $p = $this->product(['tax_id' => $this->ppn()->id]);
        $this->stock($p, 5, 40000);
        $inv = $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 2]], ['update_stock' => true]);
        DocumentService::cancel($inv, 'salah input');
        $this->assertEquals(5, $p->refresh()->qty_on_hand);
        foreach (['piutang', 'penjualan', 'hpp', 'ppn_keluaran'] as $role) {
            $this->assertEquals(0, $this->saldo($role), $role);
        }
        $this->assertBooksOk();
    }

    public function test_faktur_yang_sudah_dibayar_tidak_bisa_dibatalkan(): void
    {
        $p = $this->product(['type' => 'jasa']);
        $inv = $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 1]]);
        $pay = PaymentService::settle($inv, $this->cash()->id, 'tunai', 40000);
        $this->assertEquals(60000, $inv->refresh()->total - $inv->paid);
        try {
            DocumentService::cancel($inv);
            $this->fail('Seharusnya ditolak');
        } catch (BizException) {
        }
        PaymentService::cancel($pay);
        $this->assertEquals(0, $inv->refresh()->paid);
        DocumentService::cancel($inv);
        $this->assertBooksOk();
    }

    public function test_fifo_dan_rata_rata(): void
    {
        $fifo = $this->product(['valuation' => 'fifo']);
        $avg = $this->product();
        foreach ([$fifo, $avg] as $p) {
            $this->stock($p, 10, 1000);
            $this->stock($p, 10, 2000);
        }
        $wh = StockService::defaultWarehouse();
        $c = $this->customer();
        $a = $this->doc('faktur_jual', $c, [['product_id' => $fifo->id, 'qty' => 12]], ['update_stock' => true]);
        $b = $this->doc('faktur_jual', $c, [['product_id' => $avg->id, 'qty' => 12]], ['update_stock' => true]);
        $this->assertEquals(14000, $a->lines->first()->fresh()->cost_total);
        $this->assertEquals(18000, $b->lines->first()->fresh()->cost_total);
        $this->assertEquals(8, StockService::onHand($fifo->id, $wh));
        $this->assertBooksOk();
    }

    public function test_stok_kurang_ditolak_dan_tidak_meninggalkan_jejak(): void
    {
        $p = $this->product();
        $this->stock($p, 1, 1000);
        $doc = DocumentService::create('faktur_jual', ['partner_id' => $this->customer()->id, 'update_stock' => true], [['product_id' => $p->id, 'qty' => 2]]);
        try {
            DocumentService::submit($doc);
            $this->fail('Seharusnya ditolak');
        } catch (BizException $e) {
            $this->assertStringContainsString('tidak cukup', $e->getMessage());
        }
        $this->assertSame('draft', $doc->refresh()->status);
        $this->assertEquals(0, $this->saldo('piutang'));
        $this->assertBooksOk();
    }

    public function test_lot_kedaluwarsa_terdekat_keluar_lebih_dulu(): void
    {
        $p = $this->product(['tracking' => 'lot']);
        $this->stock($p, 5, 1000, [], ['lot_number' => 'L-LAMA', 'expired_at' => now()->addMonths(6)]);
        $this->stock($p, 5, 1000, [], ['lot_number' => 'L-DEKAT', 'expired_at' => now()->addMonth()]);
        $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 6]], ['update_stock' => true]);
        $left = StockBalance::where('product_id', $p->id)->where('qty', '>', 0)->get();
        $this->assertCount(1, $left);
        $this->assertSame('L-LAMA', Lot::find($left[0]->lot_id)->number);
        $this->assertEquals(4, $left[0]->qty);
    }

    public function test_nomor_seri_harus_satu_dan_unik(): void
    {
        $p = $this->product(['tracking' => 'seri']);
        $this->stock($p, 1, 1000, [], ['lot_number' => 'SN1']);
        $this->expectException(BizException::class);
        $this->stock($p, 1, 1000, [], ['lot_number' => 'SN1']);
    }

    public function test_paket_mengurangi_isi_dan_satuan_konversi(): void
    {
        $isi = $this->product();
        $this->stock($isi, 10, 5000);
        $paket = $this->product(['type' => 'paket', 'sale_price' => 30000]);
        $paket->kits()->create(['component_id' => $isi->id, 'qty' => 2]);
        $box = Unit::where('code', 'BOX')->value('id');
        ProductUnit::create(['product_id' => $isi->id, 'unit_id' => $box, 'factor' => 3]);
        $c = $this->customer();
        $this->doc('faktur_jual', $c, [['product_id' => $paket->id, 'qty' => 2]], ['update_stock' => true]);
        $this->assertEquals(6, $isi->refresh()->qty_on_hand);
        $inv = $this->doc('faktur_jual', $c, [['product_id' => $isi->id, 'qty' => 1, 'unit_id' => $box]], ['update_stock' => true]);
        $this->assertEquals(300000, $inv->total);
        $this->assertEquals(3, $isi->refresh()->qty_on_hand);
        $this->assertBooksOk();
    }

    public function test_transfer_opname_dan_biaya_masuk(): void
    {
        $p = $this->product();
        $v = $this->vendor();
        $po = $this->doc('pesanan_beli', $v, [['product_id' => $p->id, 'qty' => 10, 'price' => 1000, 'tax_id' => null]]);
        $receipt = DocumentService::submit(DocumentService::convert($po, 'penerimaan'));
        $main = StockService::defaultWarehouse();
        $other = Warehouse::create(['code' => 'B', 'name' => 'Gudang B'])->id;
        $t = StockEntry::create(['type' => 'transfer', 'date' => now(), 'warehouse_id' => $main, 'to_warehouse_id' => $other]);
        $t->lines()->create(['product_id' => $p->id, 'qty' => 4]);
        StockService::postEntry($t);
        $this->assertEquals(6, StockService::onHand($p->id, $main));
        $this->assertEquals(4, StockService::onHand($p->id, $other));

        $o = StockEntry::create(['type' => 'opname', 'date' => now(), 'warehouse_id' => $main]);
        $o->lines()->create(['product_id' => $p->id, 'qty' => 5]);
        StockService::postEntry($o);
        $this->assertEquals(9, $p->refresh()->qty_on_hand);
        $this->assertEquals(1000, $this->saldo('selisih_stok'));

        $lc = LandedCost::create(['date' => now(), 'receipt_id' => $receipt->id, 'description' => 'Bea masuk', 'amount' => 1000]);
        AccountingService::postLandedCost($lc);
        $this->assertEquals(900, round($p->refresh()->stock_value - 9000));
        $this->assertBooksOk();
    }

    public function test_harga_bertingkat_dan_promo(): void
    {
        $p = $this->product(['sale_price' => 10000]);
        $list = PriceList::create(['name' => 'Grosir', 'percent' => -5]);
        $list->items()->create(['product_id' => $p->id, 'min_qty' => 10, 'price' => 8000]);
        $c = $this->customer(['price_list_id' => $list->id]);
        $this->assertEquals(9500, PriceService::price($p, $c, 1)['price']);
        $this->assertEquals(8000, PriceService::price($p, $c, 10)['price']);
        Promotion::create(['name' => 'Beli 2 gratis 1', 'kind' => 'gratis', 'product_id' => $p->id, 'min_qty' => 2, 'free_product_id' => $p->id, 'free_qty' => 1]);
        Promotion::create(['name' => 'Kode hemat', 'code' => 'HEMAT', 'kind' => 'persen', 'value' => 10]);
        $r = PriceService::promo([['product' => $p, 'qty' => 4, 'price' => 10000]], 'pos', 'hemat');
        $this->assertEquals(4000, $r['discount']);
        $this->assertEquals(2, $r['free'][0]['qty']);
        $this->assertEquals(0, PriceService::promo([['product' => $p, 'qty' => 1, 'price' => 10000]])['discount']);
    }

    public function test_limit_kredit_daftar_hitam_harga_minimum(): void
    {
        $p = $this->product(['type' => 'jasa', 'min_price' => 90000]);
        $c = $this->customer(['credit_limit' => 250000]);
        $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 2]]);
        foreach ([
            fn () => $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1]]),
            fn () => $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 1, 'price' => 80000]]),
            fn () => $this->doc('faktur_jual', $this->customer(['is_blocked' => true]), [['product_id' => $p->id, 'qty' => 1]]),
        ] as $i => $try) {
            try {
                $try();
                $this->fail("Kasus $i seharusnya ditolak");
            } catch (BizException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_persetujuan_bertingkat(): void
    {
        $manager = Role::where('name', 'Pembelian')->value('id');
        $boss = Role::where('name', 'Pemilik')->value('id');
        ApprovalRule::create(['doc_type' => 'pesanan_beli', 'min_amount' => 1000000, 'level' => 1, 'role_id' => $manager]);
        ApprovalRule::create(['doc_type' => 'pesanan_beli', 'min_amount' => 1000000, 'level' => 2, 'role_id' => $boss]);
        $p = $this->product();
        $v = $this->vendor();
        $this->assertSame('terbuka', $this->doc('pesanan_beli', $v, [['product_id' => $p->id, 'qty' => 1, 'price' => 500000]])->status);
        $po = $this->doc('pesanan_beli', $v, [['product_id' => $p->id, 'qty' => 3, 'price' => 500000]]);
        $this->assertSame('menunggu', $po->status);

        $second = $po->approvals()->where('level', 2)->first();
        $this->assertFalse(ApprovalService::canDecide($second), 'Tingkat 2 harus menunggu tingkat 1');
        $buyer = User::factory()->create();
        $this->company->users()->attach($buyer->id, ['role_id' => $manager]);
        $this->actingAs($buyer);
        ApprovalService::decide(ApprovalService::pending($po), true);
        $this->assertSame('menunggu', $po->refresh()->status);
        $this->assertFalse(ApprovalService::canDecide($second->refresh()));
        $this->actingAs($this->owner);
        ApprovalService::decide($second, true);
        $this->assertSame('terbuka', $po->refresh()->status);
    }

    public function test_anggaran_memblokir_pesanan(): void
    {
        $account = Ledger::account('beban_umum');
        Budget::create(['year' => now()->year, 'name' => 'Umum', 'account_id' => $account->id, 'total' => 1000000, 'block_over' => true]);
        $v = $this->vendor();
        $this->doc('pesanan_beli', $v, [['description' => 'ATK', 'qty' => 1, 'price' => 900000]]);
        $this->expectException(BizException::class);
        $this->doc('pesanan_beli', $v, [['description' => 'Mebel', 'qty' => 1, 'price' => 1100000]]);
    }

    public function test_pajak_termasuk_harga_dan_diskon_dokumen(): void
    {
        $t = DocumentService::totals([['qty' => 1, 'price' => 111000, 'discount' => 0, 'tax' => $this->ppn()]], ['tax_inclusive' => true]);
        $this->assertEquals([11000, 111000, 100000], [$t['tax_total'], $t['total'], $t['dpp']]);
        $t = DocumentService::totals([['qty' => 2, 'price' => 100000, 'discount' => 10, 'tax' => $this->ppn()], ['qty' => 1, 'price' => 20000, 'discount' => 0, 'tax' => null]], ['discount_amount' => 20000]);
        $this->assertEquals(200000, $t['subtotal']);
        $this->assertEquals(17820, $t['tax_total']);
        $this->assertEquals(197820, $t['total']);
    }

    public function test_giro_dan_potongan_pph(): void
    {
        $p = $this->product(['type' => 'jasa', 'sale_price' => 1000000]);
        $c = $this->customer();
        $inv = $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1]]);
        $pay = PaymentService::create(['type' => 'terima', 'partner_id' => $c->id, 'method' => 'giro', 'giro_number' => 'G1', 'amount' => 1000000, 'withholding' => 20000], [$inv->id => 1000000]);
        $this->assertEquals(980000, $this->saldo('giro_masuk'));
        $this->assertEquals(20000, $this->saldo('pph_dimuka'));
        $this->assertSame('selesai', $inv->refresh()->status);
        PaymentService::clearGiro($pay, Ledger::account('bank')->id, now());
        $this->assertEquals(0, $this->saldo('giro_masuk'));
        $this->assertEquals(980000, $this->saldo('bank'));

        $inv2 = $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1]]);
        $pay2 = PaymentService::create(['type' => 'terima', 'partner_id' => $c->id, 'method' => 'giro', 'giro_number' => 'G2', 'amount' => 1000000], [$inv2->id => 1000000]);
        PaymentService::bounceGiro($pay2, now());
        $this->assertSame('terbuka', $inv2->refresh()->status);
        $this->assertBooksOk();
    }

    public function test_mata_uang_asing_dan_selisih_kurs(): void
    {
        CurrencyRate::create(['currency' => 'USD', 'date' => now()->subDay(), 'rate' => 16000]);
        $p = $this->product(['type' => 'jasa']);
        $c = $this->customer(['currency' => 'USD']);
        $inv = $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1, 'price' => 100]]);
        $this->assertEquals(1600000, $this->saldo('piutang'));
        CurrencyRate::create(['currency' => 'USD', 'date' => now(), 'rate' => 16500]);
        PaymentService::settle($inv, Ledger::account('bank')->id);
        $this->assertEquals(0, $this->saldo('piutang'));
        $this->assertEquals(-50000, $this->saldo('laba_kurs'));
        $this->assertBooksOk();
    }
}
