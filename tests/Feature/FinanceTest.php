<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Amortization;
use App\Models\Asset;
use App\Models\BankStatement;
use App\Models\CashTransaction;
use App\Models\Document;
use App\Models\Recurring;
use App\Models\Subscription;
use App\Services\AccountingService;
use App\Services\AnomalyService;
use App\Services\CompanySetup;
use App\Services\CoretaxService;
use App\Services\CsvReader;
use App\Services\DocumentService;
use App\Services\FinancialReports;
use App\Services\Ledger;
use App\Services\PaymentService;
use App\Support\Tenant;
use Tests\ErpTestCase;

class FinanceTest extends ErpTestCase
{
    public function test_jurnal_harus_seimbang(): void
    {
        $this->expectException(BizException::class);
        Ledger::post([], [['kas', 1000, 0], ['modal', 0, 900]]);
    }

    public function test_neraca_seimbang_dan_tutup_buku(): void
    {
        $year = now()->subYear()->year;
        Ledger::post(['date' => "$year-01-01"], [['bank', 50000000, 0], ['modal', 0, 50000000]]);
        Ledger::post(['date' => "$year-06-01"], [['bank', 9000000, 0], ['penjualan', 0, 9000000]]);
        Ledger::post(['date' => "$year-07-01"], [['beban_umum', 2000000, 0], ['bank', 0, 2000000]]);
        Ledger::post(['date' => "$year-08-01"], [['aset_tetap', 10000000, 0], ['bank', 0, 10000000]]);

        $bs = FinancialReports::balanceSheet("$year-12-31");
        $this->assertTrue($bs['seimbang']);
        $this->assertEquals(57000000, $bs['jumlah']['aset']);
        $closing = AccountingService::closeYear("$year-01-01", "$year-12-31", (string) $year);
        $this->assertEquals(-7000000, $this->saldo('laba_ditahan'));
        $this->assertEquals(7000000, FinancialReports::income("$year-01-01", "$year-12-31")['laba_bersih'], 'Laba rugi tahun tertutup tetap terbaca');
        $this->assertTrue(FinancialReports::balanceSheet("$year-12-31")['seimbang']);
        $cf = FinancialReports::cashFlow("$year-01-01", "$year-12-31");
        $this->assertEquals([7000000, -10000000, 50000000], [$cf['jumlah']['operasi'], $cf['jumlah']['investasi'], $cf['jumlah']['pendanaan']]);
        $this->assertEquals($cf['akhir'] - $cf['awal'], $cf['bersih']);
        try {
            Ledger::post(['date' => "$year-12-01"], [['kas', 1, 0], ['modal', 0, 1]]);
            $this->fail('Periode terkunci seharusnya menolak');
        } catch (BizException) {
        }
        AccountingService::reopen($closing);
        $this->assertEquals(0, $this->saldo('laba_ditahan'));
        $this->assertEquals(7000000, FinancialReports::income("$year-01-01", "$year-12-31")['laba_bersih']);
    }

    public function test_penyusutan_dan_pelepasan_aset(): void
    {
        $a = Asset::create(['name' => 'Laptop', 'acquired_at' => now()->subMonths(2)->startOfMonth(), 'cost' => 12000000, 'life_months' => 12]);
        $this->assertSame(3, AccountingService::depreciate(now()->format('Y-m')));
        $this->assertSame(0, AccountingService::depreciate(now()->format('Y-m')), 'Tidak boleh ganda');
        $this->assertEquals(3000000, $a->refresh()->accumulated);
        AccountingService::dispose($a, now(), 10000000, $this->cash()->id);
        $this->assertEquals(-1000000, $this->saldo('laba_aset'));
        $this->assertEquals(0, $this->saldo('akum_susut'));
        $this->assertBooksOk();
    }

    public function test_amortisasi_berulang_dan_langganan(): void
    {
        Amortization::create(['name' => 'Sewa kantor', 'total' => 10000, 'months' => 3, 'start_date' => now()->subMonths(5), 'balance_account_id' => Account::where('code', '1403')->value('id'), 'expense_account_id' => Account::where('code', '6203')->value('id')]);
        $this->assertSame(3, AccountingService::amortize(now()->format('Y-m')));
        $this->assertEquals(10000, Ledger::balance(Account::where('code', '6203')->value('id')));

        $j = Ledger::post(['date' => now()->subMonths(3)], [['beban_umum', 500, 0], ['kas', 0, 500]]);
        $r = Recurring::create(['name' => 'Iuran', 'kind' => 'jurnal', 'source_id' => $j->id, 'next_date' => now()->subMonths(2)]);
        $s = Subscription::create(['name' => 'Internet', 'partner_id' => $this->customer()->id, 'next_date' => now()->subMonth(), 'end_date' => now()->addDays(5)]);
        $s->lines()->create(['description' => 'Paket 50 Mbps', 'qty' => 1, 'price' => 300000]);
        $this->assertSame(3 + 2, AccountingService::runRecurring());
        $this->assertSame(0, AccountingService::runRecurring());
        $this->assertSame(2, Document::where('type', 'faktur_jual')->where('status', 'terbuka')->count());
        $this->assertSame('berakhir', $s->refresh()->status);
        $this->assertEquals(2000, $this->saldo('beban_umum'));
    }

    public function test_rekonsiliasi_bank_otomatis(): void
    {
        $bank = Ledger::account('bank');
        Ledger::post(['date' => '2026-05-10'], [['bank', 1500000, 0], ['modal', 0, 1500000]]);
        $tx = CashTransaction::create(['type' => 'keluar', 'date' => '2026-05-11', 'account_id' => $bank->id]);
        $tx->lines()->create(['account_id' => Ledger::account('beban_umum')->id, 'amount' => 250000]);
        PaymentService::postCash($tx);
        $file = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Tanggal;Keterangan;Debit;Kredit;Saldo\n10/05/2026;SETORAN;;1.500.000,00;1.500.000,00\n12/05/2026;BAYAR ATK;250.000,00;;1.250.000,00\n31/05/2026;BIAYA ADM;15.000,00;;1.235.000,00\n");
        $r = AccountingService::importStatement($bank->id, $file);
        $this->assertSame(['baru' => 3, 'ganda' => 0, 'cocok' => 2], $r);
        $this->assertSame(3, AccountingService::importStatement($bank->id, $file)['ganda']);
        $admin = BankStatement::where('status', 'belum')->first();
        AccountingService::journalFromStatement($admin, Ledger::account('beban_admin_bank')->id);
        $this->assertEquals(1235000, Ledger::balance($bank->id));
        $this->assertSame(0, BankStatement::where('status', 'belum')->count());
    }

    public function test_pembaca_angka_dan_tanggal(): void
    {
        foreach (['1.250.000,50' => 1250000.5, '1,250,000.50' => 1250000.5, 'Rp1.250.000' => 1250000, '(500)' => -500, '-1.500,25' => -1500.25, '12,5' => 12.5, '1.5' => 1.5, '1,000' => 1000] as $text => $want) {
            $this->assertEquals($want, CsvReader::number($text), $text);
        }
        $this->assertNull(CsvReader::number('-'));
        $this->assertSame('2026-02-01', CsvReader::date('01/02/2026'));
    }

    public function test_umur_piutang_ppn_dan_xml_coretax(): void
    {
        $p = $this->product(['type' => 'jasa', 'tax_id' => $this->ppn()->id, 'sale_price' => 1200000]);
        $c = $this->customer(['npwp' => '09.876.543.2-109.8765', 'address' => 'Jl. A & B <1>']);
        $inv = $this->doc('faktur_jual', $c, [['product_id' => $p->id, 'qty' => 1]], ['date' => now()->subDays(45), 'due_date' => now()->subDays(40)]);
        $row = FinancialReports::aging('faktur_jual')[0];
        $this->assertEquals([0, 1332000], [$row['h30'], $row['h60']]);
        $vat = FinancialReports::vat($inv->date->format('Y-m'));
        $this->assertEquals(132000, $vat['total_keluaran']);

        $c->update(['npwp' => '1111222233334444']);
        $xml = CoretaxService::invoices(Document::whereKey($inv->id)->get());
        $x = simplexml_load_string($xml);
        $t = $x->ListOfTaxInvoice->TaxInvoice[0];
        $this->assertSame('0123456789012345', (string) $x->TIN);
        $this->assertSame('04', (string) $t->TrxCode);
        $this->assertSame('1111222233334444000000', (string) $t->BuyerIDTKU);
        $g = $t->ListOfGoodService->GoodService[0];
        $this->assertSame(['1200000', '1100000', '12', '132000'], [(string) $g->TaxBase, (string) $g->OtherTaxBase, (string) $g->VATRate, (string) $g->VAT]);
        $this->assertSame('Jl. A & B <1>', (string) $t->BuyerAdress);
    }

    public function test_data_antar_perusahaan_terpisah_dan_konsolidasi(): void
    {
        $c = $this->customer(['name' => 'Rahasia A']);
        Ledger::post([], [['kas', 1000, 0], ['modal', 0, 1000]]);
        $child = CompanySetup::create(['name' => 'PT Anak', 'parent_id' => $this->company->id], $this->owner);
        Tenant::run($child, function () use ($c) {
            $this->assertNull(\App\Models\Partner::find($c->id));
            Ledger::post([], [['kas', 500, 0], ['modal', 0, 500]]);
            Ledger::post([], [['kas', 300, 0], [Account::where('code', '2105')->value('id'), 0, 300]]);
        });
        Ledger::post([], [[Account::where('code', '1202')->value('id'), 300, 0], ['kas', 0, 300]]);
        $r = FinancialReports::consolidated($this->company, now()->startOfYear()->format('Y-m-d'), now()->format('Y-m-d'));
        $this->assertEquals(1500, $r['neraca']['aset']['1101']['total']);
        $this->assertArrayNotHasKey('1202', $r['neraca']['aset']);
        $this->assertEquals(0, $r['eliminasi']);
    }

    public function test_anomali_faktur_ganda_dan_harga_naik(): void
    {
        $p = $this->product();
        $this->stock($p, 1, 1000, ['reference' => 'INV-9']);
        $this->stock($p, 2, 1000, ['reference' => 'inv-9']);
        $this->stock($p, 1, 1000);
        $this->stock($p, 1, 2000);
        $titles = array_column(AnomalyService::scan(), 'judul');
        $this->assertContains('Kemungkinan faktur pemasok ganda', $titles);
        $this->assertContains('Harga beli naik tajam', $titles);
    }

    public function test_prakiraan_kas(): void
    {
        $p = $this->product(['type' => 'jasa']);
        $this->doc('faktur_jual', $this->customer(), [['product_id' => $p->id, 'qty' => 1]], ['due_date' => now()->addDays(10)]);
        $rows = FinancialReports::cashForecast(4);
        $this->assertEquals([0, 100000], [$rows[0]['masuk'], $rows[1]['masuk']]);
    }
}
