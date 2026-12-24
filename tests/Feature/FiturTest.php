<?php

namespace Tests\Feature;

use App\Erp\ErpPage;
use App\Erp\Importer;
use App\Filament\Pages\Akuntansi\LabaRugi;
use App\Filament\Pages\Crm\PapanProspek;
use App\Filament\Pages\Laporan\PembuatLaporan;
use App\Filament\Pages\Pengaturan\PengaturanPerusahaan;
use App\Filament\Pages\Pengaturan\Pengguna;
use App\Filament\Pages\Pengaturan\TokenApi;
use App\Filament\Pages\Persediaan\StokGudang;
use App\Filament\Pages\Pos\Kasir;
use App\Filament\Pages\Sdm\RuangSaya;
use App\Filament\Resources\Akuntansi\Pages\CreateJournal;
use App\Filament\Resources\Crm\Pages\CreateLead;
use App\Filament\Resources\Penjualan\Pages\CreateInvoice;
use App\Filament\Resources\Penjualan\Pages\ViewInvoice;
use App\Filament\Resources\Persediaan\Pages\CreateProduct;
use App\Filament\Resources\Persediaan\ProductResource;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Applicant;
use App\Models\Attendance;
use App\Models\BaseModel;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Document;
use App\Models\JobOpening;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\KbArticle;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Payslip;
use App\Models\PosRegister;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\RfqBid;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\GatewayService;
use App\Services\Ledger;
use App\Services\MarketplaceService;
use App\Services\PortalService;
use App\Services\ReportBuilder;
use App\Support\Perm;
use App\Support\Tenant;
use Filament\Actions\ActionGroup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\DemoTestCase;

/** Alur lewat layar, halaman publik, API, dan webhook dengan data contoh. */
class FiturTest extends DemoTestCase
{
    protected Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::where('slug', 'kopi-nusantara-jaya')->firstOrFail();
        $this->masuk('pemilik');
    }

    protected function masuk(string $who): User
    {
        $this->flushSession();
        $u = User::where('email', $who.'@demo.test')->first();
        $this->actingAs($u);
        Perm::flush();
        filament()->setCurrentPanel(filament()->getPanel('app'));
        filament()->setTenant($this->c, true);
        Tenant::set($this->c);

        return $u;
    }

    protected function sku(string $sku): Product
    {
        return Product::where('sku', $sku)->firstOrFail();
    }

    protected function seimbang(): void
    {
        Tenant::set($this->c);
        $sum = JournalLine::whereHas('journal', fn ($q) => $q->where('status', 'posted'))->selectRaw('SUM(debit) d, SUM(credit) c')->first();
        $this->assertEqualsWithDelta($sum->d, $sum->c, 0.01);
        $stock = (float) Product::where('type', 'stok')->sum('stock_value');
        $books = Ledger::balance(Ledger::account('persediaan')->id);
        $this->assertEqualsWithDelta($stock, $books, 1, 'Nilai stok harus sama dengan buku besar');
    }

    public function test_formulir_dan_tindakan_di_layar(): void
    {
        $this->seimbang();
        $p = $this->sku('KOP-GAYO200');
        $partner = Partner::where('name', 'Kedai Pagi Hari')->first();
        $before = (float) $p->qty_on_hand;
        $lw = Livewire::test(CreateInvoice::class)->fillForm(['partner_id' => $partner->id, 'date' => now()->format('Y-m-d'), 'update_stock' => true]);
        $key = array_key_first($lw->get('data.lines'));
        $lw->set("data.lines.$key.product_id", $p->id)->assertSet("data.lines.$key.description", $p->name)->set("data.lines.$key.qty", 3)->call('create')->assertHasNoFormErrors();
        $doc = Document::where('type', 'faktur_jual')->latest('id')->first();
        $this->assertSame('draft', $doc->status);
        $this->assertCount(1, $doc->lines);
        $this->assertGreaterThan(0, $doc->total);
        $view = Livewire::test(ViewInvoice::class, ['record' => $doc->id])->callAction('posting')->assertHasNoActionErrors();
        $this->assertSame('terbuka', $doc->refresh()->status);
        $this->assertEquals($before - 3, (float) $p->refresh()->qty_on_hand);
        $view->callAction('bayar', ['jumlah' => $doc->total, 'tanggal' => now()->format('Y-m-d'), 'metode' => 'transfer', 'account_id' => Ledger::account('bank')->id])->assertHasNoActionErrors();
        $this->assertSame('selesai', $doc->refresh()->status);

        // Isian wajib dan aturan bisnis tampil sebagai pesan, bukan galat.
        Livewire::test(CreateInvoice::class)->fillForm(['partner_id' => null])->call('create')->assertHasFormErrors(['partner_id' => 'required']);

        Livewire::test(CreateProduct::class)->fillForm(['sku' => 'BARU-1', 'name' => 'Barang baru', 'type' => 'stok', 'unit_id' => Unit::where('code', 'PCS')->value('id'), 'sale_price' => 10000])->call('create')->assertHasNoFormErrors();
        $this->assertNotNull($this->sku('BARU-1'));
        Livewire::test(CreateLead::class)->fillForm(['name' => 'Prospek uji', 'lead_stage_id' => LeadStage::value('id')])->call('create')->assertHasNoFormErrors();
        $lead = Lead::where('name', 'Prospek uji')->firstOrFail();
        Livewire::test(PapanProspek::class)->call('move', $lead->id, (string) LeadStage::where('kind', 'menang')->value('id'));
        $this->assertNotNull($lead->refresh()->closed_at);

        $lw = Livewire::test(CreateJournal::class)->fillForm(['date' => now()->format('Y-m-d'), 'description' => 'Uji jurnal']);
        $keys = array_keys($lw->get('data.baris'));
        $this->assertGreaterThanOrEqual(1, count($keys));
        $bad = [['account_id' => Ledger::account('kas')->id, 'debit' => 1000, 'credit' => 0], ['account_id' => Ledger::account('modal')->id, 'debit' => 0, 'credit' => 900]];
        $lw->set('data.baris', ['a' => $bad[0], 'b' => $bad[1]])->call('create');
        $this->assertNull(Journal::where('description', 'Uji jurnal')->first(), 'Jurnal timpang tidak boleh tersimpan');
        $bad[1]['credit'] = 1000;
        $lw->set('data.baris', ['a' => $bad[0], 'b' => $bad[1]])->call('create')->assertHasNoFormErrors();
        $this->assertNotNull(Journal::where('description', 'Uji jurnal')->first());
        $this->seimbang();
    }

    public function test_kasir_buka_jual_tutup(): void
    {
        $this->masuk('kasir');
        $p = $this->sku('KOP-HOUSE200');
        $before = (float) $p->qty_on_hand;
        $lw = Livewire::test(Kasir::class)->set('register', PosRegister::value('id'))->set('kasAwal', 200000)->call('buka');
        $this->assertNotNull($lw->get('sesi'));
        $this->assertNotEmpty($lw->instance()->cari('house'));
        $this->assertNotEmpty($lw->instance()->cari($p->barcode));
        $cart = [['id' => $p->id, 'qty' => 2], ['id' => $this->sku('MNM-LATTE')->id, 'qty' => 1]];
        $q = $lw->instance()->hitung($cart);
        $this->assertGreaterThan(100000, $q['total']);
        // Uang kurang ditolak.
        $this->assertNull($lw->instance()->bayar($cart, [['cara' => 'tunai', 'jumlah' => 1000]]));
        $struk = $lw->instance()->bayar($cart, [['cara' => 'qris', 'jumlah' => 50000], ['cara' => 'tunai', 'jumlah' => $q['total'] - 50000 + 10000]]);
        $this->assertNotNull($struk);
        $this->assertEquals($before - 2, (float) $p->refresh()->qty_on_hand);
        $doc = Document::where('channel', 'pos')->latest('id')->first();
        $this->get(route('cetak.struk', $doc->id))->assertOk()->assertSee($doc->number);
        $lw->set('kasAkhir', 200000 + $q['total'] - 50000)->call('tutup')->assertSet('sesi', null);
        $this->masuk('pemilik');
        $this->seimbang();
    }

    public function test_halaman_publik(): void
    {
        auth()->logout();
        $slug = $this->c->slug;
        $partner = Partner::where('name', 'Kafe Senja')->first();
        $portal = PortalService::link($partner);
        $this->get($portal)->assertOk()->assertSee('Kafe Senja');
        $this->post($portal, ['subject' => 'Tanya kiriman', 'description' => 'Kapan sampai?'])->assertRedirect();
        Tenant::set($this->c);
        $t = Ticket::where('subject', 'Tanya kiriman')->firstOrFail();
        $this->get(route('tiket.lihat', $t->token))->assertOk()->assertSee($t->number);
        $this->post(route('tiket.lihat', $t->token), ['pesan' => 'Halo?'])->assertRedirect();
        $this->assertSame(1, $t->comments()->count());

        Tenant::set($this->c);
        $q = Document::where('type', 'penawaran')->where('status', 'terbuka')->firstOrFail();
        $this->get(route('dokumen.publik', $q->token))->assertOk()->assertSee($q->number);
        $this->assertSame('application/pdf', $this->get(route('dokumen.unduh', $q->token))->assertOk()->headers->get('content-type'));
        $this->post(route('dokumen.jawab', $q->token), ['jawaban' => 'terima', 'nama' => 'Rudi'])->assertSessionHas('ok');
        Tenant::set($this->c);
        $this->assertTrue(Document::where('source_id', $q->id)->where('type', 'pesanan_jual')->exists());
        $this->post(route('dokumen.jawab', $q->token), ['jawaban' => 'tolak', 'nama' => 'Rudi'])->assertSessionHas('galat');

        Tenant::set($this->c);
        $draft = Document::where('type', 'faktur_jual')->where('status', 'draft')->firstOrFail();
        $this->get(route('dokumen.publik', $draft->token))->assertNotFound();
        $this->get('/d/'.str_repeat('a', 40))->assertNotFound();

        $this->get("/bantuan/$slug")->assertOk()->assertSee('membersihkan');
        Tenant::set($this->c);
        $this->get("/bantuan/$slug/".KbArticle::value('slug'))->assertOk();
        $this->post("/bantuan/$slug", ['contact_name' => 'A', 'contact_email' => 'a@b.test', 'subject' => 'Umum', 'description' => 'isi'])->assertRedirect();

        Storage::fake('local');
        $job = $this->get("/karier/$slug")->assertOk()->assertSee('Barista');
        Tenant::set($this->c);
        $jobSlug = JobOpening::value('slug');
        $this->get("/karier/$slug/$jobSlug")->assertOk();
        $this->post("/karier/$slug/$jobSlug", ['name' => 'Pelamar', 'email' => 'p@l.test', 'phone' => '0812', 'cv' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload')])->assertStatus(302)->assertSessionHasErrors('cv');
        $this->post("/karier/$slug/$jobSlug", ['name' => 'Pelamar', 'email' => 'p@l.test', 'phone' => '0812', 'cv' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        Tenant::set($this->c);
        $this->assertTrue(Applicant::where('email', 'p@l.test')->exists());

        $k = Contract::first();
        $r = PortalService::requestSignature($k, ['nama' => 'Bu Rina']);
        $this->get(route('ttd', $r->token))->assertOk()->assertSee('Bu Rina');
        $png = 'data:image/png;base64,'.base64_encode(str_repeat('gambar', 80));
        $this->post(route('ttd', $r->token), ['nama' => 'Bu Rina', 'gambar' => $png])->assertSessionHasErrors('setuju');
        $this->post(route('ttd', $r->token), ['nama' => 'Bu Rina', 'gambar' => $png, 'setuju' => '1'])->assertSessionHas('ok');
        $this->assertSame('ditandatangani', $r->refresh()->status);

        Tenant::set($this->c);
        $b = RfqBid::first();
        $this->get(route('vendor.penawaran', $b->token))->assertOk();
    }

    public function test_toko_online_sampai_lunas_lewat_gateway(): void
    {
        $this->c->saveSettings(['gateway.provider' => 'midtrans', 'gateway.key' => 'SB-kunci-uji']);
        auth()->logout();
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/x'], 201)]);
        $slug = $this->c->slug;
        $p = $this->sku('KOP-TOR200');
        $this->get("/toko/$slug")->assertOk()->assertSee('Toraja');
        $this->get("/toko/$slug?cari=gAYo")->assertOk()->assertSee('Gayo')->assertDontSee('Dripper');
        $this->post("/toko/$slug/isi", ['id' => $p->id, 'qty' => 2])->assertRedirect();
        $this->get("/toko/$slug/keranjang")->assertOk()->assertSee($p->name);
        $this->post("/toko/$slug/pesan", ['nama' => 'Pembeli', 'telepon' => '0812', 'alamat' => 'Jl. A'])->assertRedirect();
        Tenant::set($this->c);
        $inv = Document::where('type', 'faktur_jual')->latest('id')->first();
        $this->assertSame('terbuka', $inv->status);
        $this->post(route('dokumen.bayar', $inv->token))->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/x');
        Tenant::set($this->c);
        $ref = $inv->refresh()->meta['gateway']['ref'];
        $gross = number_format($inv->total, 2, '.', '');
        $body = ['order_id' => $ref, 'status_code' => '200', 'gross_amount' => $gross, 'transaction_status' => 'settlement'];
        $url = "/webhook/bayar/$slug/midtrans";
        $this->postJson($url, $body + ['signature_key' => 'palsu'])->assertForbidden();
        $body['signature_key'] = hash('sha512', $ref.'200'.$gross.'SB-kunci-uji');
        $this->postJson($url, $body)->assertOk();
        $this->postJson($url, $body)->assertOk();
        Tenant::set($this->c);
        $this->assertSame('selesai', $inv->refresh()->status);
        $this->assertSame(1, Payment::where('gateway_ref', $ref)->count());
        // Barang yang sudah ditagih tetap bisa dikirim tanpa ditagih dua kali.
        $so = Document::find($inv->source_id);
        $sj = DocumentService::submit(DocumentService::convert($so->refresh(), 'pengiriman'));
        $this->assertSame('selesai', $so->refresh()->status);
        $this->masuk('pemilik');
        $this->seimbang();

        $this->c->saveSettings(['gateway.provider' => 'xendit', 'gateway.callback' => 'rahasia']);
        $this->postJson("/webhook/bayar/$slug/xendit", ['external_id' => 'x', 'status' => 'PAID'], ['x-callback-token' => 'salah'])->assertForbidden();
        $this->assertTrue(GatewayService::enabled());
    }

    public function test_api(): void
    {
        $this->getJson('/api/v1/produk')->assertUnauthorized();
        $make = function (string $who, array $can) {
            $plain = 'erp_'.bin2hex(random_bytes(8));
            Tenant::set($this->c);
            ApiToken::create(['user_id' => User::where('email', $who.'@demo.test')->value('id'), 'name' => 'uji', 'token' => hash('sha256', $plain), 'abilities' => $can]);

            return ['Authorization' => 'Bearer '.$plain];
        };
        $own = $make('pemilik', ['baca', 'tulis']);
        $read = $make('pemilik', ['baca']);
        $cash = $make('kasir', ['baca', 'tulis']);
        foreach (['produk', 'mitra', 'prospek', 'tiket', 'proyek', 'karyawan', 'akun', 'jurnal', 'pembayaran', 'stok', 'dokumen/faktur_jual', 'dokumen/pesanan_beli'] as $path) {
            $this->getJson("/api/v1/$path", $own)->assertOk()->assertJsonStructure(['data']);
        }
        $this->getJson('/api/v1/tidakada', $own)->assertNotFound();
        $this->postJson('/api/v1/produk', ['name' => 'X'], $read)->assertForbidden();
        $this->getJson('/api/v1/jurnal', $cash)->assertForbidden();
        $id = $this->postJson('/api/v1/produk', ['name' => 'Dari API', 'sku' => 'API-1', 'sale_price' => 5000], $own)->assertCreated()->json('data.id');
        $this->putJson("/api/v1/produk/$id", ['sale_price' => 7000], $own)->assertOk()->assertJsonPath('data.sale_price', 7000);
        $this->postJson('/api/v1/produk', [], $own)->assertStatus(422);
        Tenant::set($this->c);
        $partner = Partner::where('name', 'PT Kantor Digital Maju')->first();
        $body = ['partner_id' => $partner->id, 'reference' => 'WEB-1', 'posting' => true, 'update_stock' => true, 'lines' => [['product_id' => $this->sku('KOP-GAYO200')->id, 'qty' => 2]]];
        $one = $this->postJson('/api/v1/dokumen/faktur_jual', $body, $own)->assertCreated()->assertJsonPath('data.status', 'terbuka')->json('data');
        $this->assertSame($one['id'], $this->postJson('/api/v1/dokumen/faktur_jual', $body, $own)->assertOk()->json('data.id'));
        Tenant::set($this->c);
        $this->postJson('/api/v1/bayar', ['document_id' => $one['id'], 'account_id' => Ledger::account('bank')->id], $own)->assertCreated();
        $this->postJson('/api/v1/bayar', ['document_id' => $one['id'], 'account_id' => Account::first()->id], $own)->assertStatus(422);
        // Data perusahaan lain ditolak.
        $other = Company::where('slug', 'kopi-nusantara-retail')->first();
        $foreign = Tenant::run($other, fn () => Partner::create(['name' => 'Rahasia']));
        $this->getJson('/api/v1/mitra/'.$foreign->id, $own)->assertNotFound();
        $this->postJson('/api/v1/dokumen/faktur_jual', ['partner_id' => $foreign->id] + $body, $own)->assertStatus(422);
        $this->masuk('pemilik');
        $this->seimbang();
    }

    public function test_cetakan(): void
    {
        $this->masuk('pemilik');
        $id = fn (string $class, array $w = []) => $class::where($w)->latest('id')->value('id');
        $urls = [];
        foreach (Document::whereIn('status', ['terbuka', 'selesai'])->get()->unique('type') as $d) {
            $urls[] = route('cetak.dokumen', $d->id);
        }
        $urls[] = route('cetak.kuitansi', $id(Payment::class));
        $urls[] = route('cetak.spk', $id(ProductionOrder::class));
        $urls[] = route('cetak.slip', $id(Payslip::class));
        foreach ($urls as $u) {
            $r = $this->get($u)->assertOk();
            $this->assertStringStartsWith('%PDF', $r->getContent(), $u);
        }
        $this->get(route('cetak.label', ['ids' => $this->sku('KOP-GAYO200')->id, 'jumlah' => 3]))->assertOk()->assertSee('<svg', false);
        // Karyawan hanya boleh membuka slipnya sendiri.
        $me = $this->masuk('kasir');
        $mine = Payslip::whereHas('employee', fn ($q) => $q->where('user_id', $me->id))->value('id');
        $not = Payslip::whereHas('employee', fn ($q) => $q->where('user_id', '!=', $me->id))->value('id');
        $this->get(route('cetak.slip', $mine))->assertOk();
        $this->get(route('cetak.slip', $not))->assertForbidden();
        $this->flushSession();
        auth()->logout();
        $this->get(route('cetak.slip', $mine))->assertRedirect();
    }

    public function test_pengaturan_pengguna_laporan(): void
    {
        $lw = Livewire::test(PengaturanPerusahaan::class)->set('data.name', 'Kopi Nusantara Baru')->call('simpan')->assertHasNoFormErrors();
        $this->assertSame('Kopi Nusantara Baru', $this->c->refresh()->name);
        $this->assertEquals(15000, Tenant::setting('shop.shipping'));
        Livewire::test(Pengguna::class)->callAction('undang', ['name' => 'Staf Baru', 'email' => 'staf@demo.test', 'password' => 'katasandi1', 'role_id' => Role::where('name', 'Kasir')->value('id')])->assertHasNoActionErrors();
        $u = User::where('email', 'staf@demo.test')->firstOrFail();
        $this->assertTrue($u->canAccessTenant($this->c));
        Livewire::test(Pengguna::class)->call('keluarkan', $u->id);
        $this->assertFalse($u->refresh()->canAccessTenant($this->c));
        // Pemilik terakhir tidak bisa mencabut hak dirinya sendiri.
        Livewire::test(Pengguna::class)->call('keluarkan', auth()->id());
        $this->assertTrue(auth()->user()->canAccessTenant($this->c));
        Livewire::test(TokenApi::class)->callAction('buat', ['nama' => 'Situs', 'tulis' => true])->assertHasNoActionErrors()->assertSee('erp_');

        $lw = Livewire::test(PembuatLaporan::class)->set('kelompok', 'produk')->set('silang', 'bulan')->assertOk()->assertSee('Kopi Gayo');
        foreach (array_keys(ReportBuilder::available()) as $s) {
            $lw->set('sumber', $s)->assertOk();
        }
        $lw->set('nama', 'Uji')->call('simpan')->assertHasNoErrors()->call('unduh')->assertFileDownloaded();
        foreach ([LabaRugi::class, StokGudang::class] as $page) {
            foreach (['xlsx', 'csv', 'pdf'] as $type) {
                Livewire::test($page)->call('export', $type)->assertFileDownloaded();
            }
        }
        $this->masuk('kasir');
        Livewire::test(RuangSaya::class)->call('absen')->assertOk();
        $this->assertNotNull(Attendance::where('date', now()->format('Y-m-d'))->first());
        Livewire::test(Pengguna::class)->assertForbidden();
    }

    public function test_impor_dan_perintah_harian(): void
    {
        $f = tempnam(sys_get_temp_dir(), 'mp');
        file_put_contents($f, "No. Pesanan,Status Pesanan,Nomor Referensi SKU,Nama Produk,Harga Setelah Diskon,Jumlah,Username (Pembeli)\n2412A,Perlu Dikirim,KOP-GAYO200,Kopi,78.000,2,budi\n2412A,Perlu Dikirim,KOP-TOR200,Kopi,88.000,1,budi\n2412B,Batal,KOP-GAYO200,Kopi,78.000,1,ani\n2412C,Perlu Dikirim,TIDAK-ADA,Kopi,78.000,1,ani\n");
        $r = MarketplaceService::import($f, 'shopee');
        $this->assertSame([1, 1, 1], [$r['berhasil'], $r['lewat'], count($r['gagal'])]);
        $d = Document::where('reference', '2412A')->firstOrFail();
        $this->assertEquals(244000, $d->total);
        $this->assertSame(0, MarketplaceService::import($f, 'shopee')['berhasil']);

        file_put_contents($f, "SKU;Nama;Harga jual\nIMP-1;Impor satu;Rp12.500\nKOP-GAYO200;Kopi Gayo sangrai 200 g;79.000\n;Tanpa SKU;abc\n");
        $b = Importer::run(ProductResource::class, $f);
        $this->assertEquals(12500, $this->sku('IMP-1')->sale_price, json_encode($b->errors));
        $this->assertEquals(79000, $this->sku('KOP-GAYO200')->sale_price);
        unlink($f);

        $this->artisan('erp:harian')->assertSuccessful();
        $this->artisan('erp:harian')->assertSuccessful();
        Tenant::set($this->c);
        $this->seimbang();
    }

    /** Membuka lalu menyimpan ulang satu data di tiap layar tidak boleh galat dan tidak boleh mengubah isinya. */
    public function test_ubah_tanpa_perubahan_tidak_merusak_data(): void
    {
        $bad = [];
        $n = 0;
        // Kunci kosong yang ditambahkan formulir bukan perubahan isi.
        $bersih = function ($v) use (&$bersih) {
            return is_array($v) ? array_filter(array_map($bersih, $v), fn ($x) => $x !== null && $x !== []) : $v;
        };
        foreach (filament()->getPanel('app')->getResources() as $r) {
            $record = $r::getEloquentQuery()->latest('id')->limit(30)->get()->first(fn ($x) => $r::canEdit($x));
            if (! $record) {
                continue;
            }
            $pages = $r::getPages();
            $before = $bersih($record->fresh()->toArray());
            try {
                if (isset($pages['edit'])) {
                    $lw = Livewire::test($pages['edit']->getPage(), ['record' => $record->getKey()])->call('save');
                } else {
                    $lw = Livewire::test($pages['index']->getPage())->callTableAction('edit', $record);
                }
                $errors = $lw->errors()->all();
                $errors && $bad[] = class_basename($r).': '.implode(' ', $errors);
            } catch (\Throwable $e) {
                $bad[] = class_basename($r).' galat: '.mb_substr($e->getMessage(), 0, 200).' @'.basename($e->getFile()).':'.$e->getLine();
            }
            $diff = array_keys(array_diff_assoc(array_map(json_encode(...), $bersih($record->fresh()?->toArray() ?? [])), array_map(json_encode(...), $before)));
            $diff = array_diff($diff, ['updated_at']);
            foreach ($diff as $k) {
                $bad[] = class_basename($r)." berubah: $k ".mb_substr(json_encode($before[$k] ?? null), 0, 120).' => '.mb_substr(json_encode($record->fresh()->$k), 0, 120);
            }
            $n++;
        }
        $this->assertSame([], $bad, implode("\n", $bad));
        $this->assertGreaterThan(50, $n);
    }

    /** @return array<int, array{0: string, 1: array, 2: ?array}> layar, parameter, dan baris contohnya */
    protected function layar(): array
    {
        $panel = filament()->getPanel('app');
        $out = [];
        foreach ($panel->getPages() as $p) {
            $out[] = [$p, [], null];
        }
        foreach ($panel->getResources() as $r) {
            $pages = $r::getPages();
            $rows = $r::getEloquentQuery()->latest('id')->limit(200)->get()->unique('status')->take(4);
            $out[] = [$pages['index']->getPage(), [], $rows->all()];
            foreach (isset($pages['view']) ? $rows : [] as $row) {
                $out[] = [$pages['view']->getPage(), ['record' => $row->getKey()], null];
            }
        }

        return $out;
    }

    /** Jalankan $do untuk tiap tombol yang terlihat: (layar, parameter, nama tombol, baris atau null). */
    protected function tiapTombol(\Closure $do): array
    {
        $bad = [];
        $flat = function (array $actions) use (&$flat) {
            $out = [];
            foreach ($actions as $a) {
                array_push($out, ...($a instanceof ActionGroup ? $flat($a->getActions()) : [$a]));
            }

            return $out;
        };
        $try = function (string $where, \Closure $run) use (&$bad) {
            try {
                $run();
            } catch (\Throwable $e) {
                $bad[] = $where.': '.mb_substr($e->getMessage(), 0, 220).' @'.basename($e->getFile()).':'.$e->getLine();
            }
        };
        foreach ($this->layar() as [$page, $with, $rows]) {
            if (is_subclass_of($page, ErpPage::class) && ! $page::canAccess()) {
                continue;
            }
            $name = class_basename($page).' '.implode($with);
            $try($name, function () use ($page, $with, $rows, $flat, $try, $name, $do) {
                $lw = Livewire::test($page, $with);
                $m = new \ReflectionMethod($lw->instance(), 'getHeaderActions');
                foreach ($flat($m->invoke($lw->instance())) as $a) {
                    $a->livewire($lw->instance());
                    if ($a->isVisible() && ! $a->getUrl()) {
                        $try($name.' > '.$a->getName(), fn () => $do($page, $with, $a->getName(), null));
                    }
                }
                foreach ($rows ?? [] as $row) {
                    foreach ($flat($lw->instance()->getTable()->getRecordActions()) as $a) {
                        $a = $a->getClone()->group(null)->record($row);
                        if ($a->isVisible() && ! $a->getUrl()) {
                            $try($name.' baris > '.$a->getName(), fn () => $do($page, $with, $a->getName(), $row));
                        }
                    }
                }
            });
        }

        return $bad;
    }

    /** Setiap tombol di semua layar bisa dibuka formulirnya. */
    public function test_semua_tombol_bisa_dibuka(): void
    {
        $n = 0;
        $bad = $this->tiapTombol(function ($page, $with, $key, $row) use (&$n) {
            $row ? Livewire::test($page)->mountTableAction($key, $row)->assertOk() : Livewire::test($page, $with)->mountAction($key)->assertOk();
            $n++;
        });
        $this->assertSame([], $bad, implode("\n", $bad));
        $this->assertGreaterThan(200, $n);
    }

    /** Peran yang hanya boleh melihat tidak mendapat tombol yang mengubah data. */
    public function test_peran_hanya_lihat_tidak_bisa_mengubah(): void
    {
        $role = Role::create(['name' => 'Pengamat', 'permissions' => array_map(fn ($m) => $m.'.lihat', array_keys(Perm::MODULES))]);
        $u = User::create(['name' => 'Pengamat', 'email' => 'pengamat@demo.test', 'password' => 'katasandi1', 'is_active' => true]);
        $this->c->users()->attach($u->id, ['role_id' => $role->id]);
        $this->masuk('pengamat');
        $seen = [];
        $bad = $this->tiapTombol(function ($page, $with, $key) use (&$seen) {
            $seen[class_basename($page).' > '.$key] = true;
        });
        // Mengunduh tidak mengubah data; cuti, lembur, dan klaim di Ruang saya serta Obrolan adalah hak setiap pengguna.
        $seen = array_values(array_filter(array_keys($seen), fn ($k) => ! preg_match('/> (ekspor_|xlsx|csv|pdf|xml|unduh|transfer$|bupot$|rinci$|jejak$|galat$)/', $k) && ! str_starts_with($k, 'RuangSaya') && ! str_starts_with($k, 'Obrolan')));
        $this->assertSame([], $seen, implode("\n", $seen));
        $this->assertSame([], $bad, implode("\n", $bad));
    }

    /** Setiap model milik perusahaan tidak boleh terbaca dari perusahaan lain. */
    public function test_isolasi_perusahaan(): void
    {
        $other = Company::where('slug', 'kopi-nusantara-retail')->first();
        $leak = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! is_subclass_of($class, BaseModel::class) || (new \ReflectionClass($class))->isAbstract() || ! in_array('App\\Models\\Concerns\\BelongsToCompany', class_uses_recursive($class), true)) {
                continue;
            }
            $ids = Tenant::run($this->c, fn () => $class::limit(5)->pluck('id')->all());
            $n = $ids ? Tenant::run($other, fn () => $class::whereIn('id', $ids)->count()) : 0;
            $n && $leak[] = $class;
        }
        $this->assertSame([], $leak);
        $this->assertGreaterThan(0, StockBalance::count());
    }
}
