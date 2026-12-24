<?php

namespace Tests;

use App\Models\Account;
use App\Models\Company;
use App\Models\Document;
use App\Models\JournalLine;
use App\Models\Partner;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMove;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\User;
use App\Services\AutomationService;
use App\Services\CompanySetup;
use App\Services\DocumentService;
use App\Services\Ledger;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;

abstract class ErpTestCase extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        AutomationService::flush();
        $this->owner = User::factory()->create(['is_active' => true]);
        $this->company = CompanySetup::create(['name' => 'PT Uji Coba', 'npwp' => '0123456789012345'], $this->owner);
        Tenant::set($this->company);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        Tenant::set(null);
        parent::tearDown();
    }

    protected function customer(array $a = []): Partner
    {
        return Partner::create($a + ['name' => 'Toko Maju', 'is_customer' => true]);
    }

    protected function vendor(array $a = []): Partner
    {
        return Partner::create($a + ['name' => 'CV Pemasok', 'is_customer' => false, 'is_vendor' => true]);
    }

    protected function product(array $a = []): Product
    {
        return Product::create($a + ['name' => 'Barang '.fake()->unique()->numerify('###'), 'type' => 'stok', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'sale_price' => 100000])->refresh();
    }

    protected function ppn(): Tax
    {
        return Tax::where('code', 'PPN')->first();
    }

    protected function doc(string $type, Partner $p, array $lines, array $a = []): Document
    {
        return DocumentService::submit(DocumentService::create($type, $a + ['partner_id' => $p->id], $lines));
    }

    /** Beli langsung supaya ada stok. */
    protected function stock(Product $p, float $qty, float $price, array $a = [], array $line = []): Document
    {
        return $this->doc('faktur_beli', Partner::where('is_vendor', true)->first() ?? $this->vendor(), [['product_id' => $p->id, 'qty' => $qty, 'price' => $price, 'tax_id' => null] + $line], $a + ['update_stock' => true]);
    }

    protected function saldo(string $role): float
    {
        return Ledger::balance(Ledger::account($role)->id);
    }

    protected function cash(): Account
    {
        return Ledger::account('kas');
    }

    /** Buku besar selalu seimbang dan nilai stok sama dengan akun persediaan. */
    protected function assertBooksOk(): void
    {
        $this->assertEqualsWithDelta(JournalLine::sum('debit'), JournalLine::sum('credit'), 0.01, 'Buku besar tidak seimbang');
        $stock = Account::where('subtype', 'persediaan')->pluck('id')->all();
        $this->assertEqualsWithDelta((float) Product::sum('stock_value'), Ledger::balance($stock), 0.05, 'Nilai stok berbeda dari buku besar');
        foreach (Product::where('type', 'stok')->get() as $p) {
            $this->assertEqualsWithDelta($p->qty_on_hand, (float) StockBalance::where('product_id', $p->id)->sum('qty'), 0.0001);
            $this->assertEqualsWithDelta($p->qty_on_hand, (float) StockMove::where('product_id', $p->id)->sum('qty'), 0.0001);
        }
        $ar = (float) Document::where('type', 'faktur_jual')->whereIn('status', ['terbuka', 'selesai'])->get()->sum(fn ($d) => ($d->total - $d->paid) * $d->rate)
            - (float) Document::where('type', 'retur_jual')->where('status', 'selesai')->get()->sum(fn ($d) => ($d->total - $d->paid) * $d->rate);
        $this->assertEqualsWithDelta($ar, $this->saldo('piutang'), 0.05, 'Piutang berbeda dari buku besar');
    }
}
