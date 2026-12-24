<?php

namespace Tests\Feature;

use App\Erp\CompanyForm;
use App\Exceptions\BizException;
use App\Jobs\SendOutbox;
use App\Models\Account;
use App\Models\BankLink;
use App\Models\BankStatement;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\MarketplaceItem;
use App\Models\MarketplaceShop;
use App\Models\OutboxMessage;
use App\Models\Partner;
use App\Models\PayrollRun;
use App\Models\Product;
use App\Models\SignRequest;
use App\Models\Tax;
use App\Models\TaxSlip;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\AccountingService;
use App\Services\BankFeedService;
use App\Services\CoretaxService;
use App\Services\DocumentService;
use App\Services\Marketplace\Tiktok;
use App\Services\MarketplaceSync;
use App\Services\MekariService;
use App\Services\PaymentService;
use App\Services\PayrollService;
use App\Services\TaxSlipService;
use App\Support\Pdf;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\DemoTestCase;

/** Penghubung ke layanan luar diuji dengan jawaban tiruan yang bentuknya mengikuti dokumentasi masing-masing. */
class PenghubungTest extends DemoTestCase
{
    protected Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->c = Company::where('slug', 'kopi-nusantara-jaya')->firstOrFail();
        $this->c->update(['npwp' => '0012345678901000', 'nitku' => null]);
        Tenant::set($this->c);
        $this->actingAs(User::where('email', 'pemilik@demo.test')->first());
    }

    protected function atur(array $values): void
    {
        $s = $this->c->settings ?? [];
        foreach ($values as $k => $v) {
            data_set($s, $k, $v);
        }
        $this->c->update(['settings' => $s]);
        Tenant::set($this->c->refresh());
    }

    protected function xml(string $xml): \SimpleXMLElement
    {
        $x = simplexml_load_string($xml);
        $this->assertNotFalse($x);

        return $x;
    }

    protected function faktur(string $type = 'faktur_jual', float $price = 1_000_000): Document
    {
        $p = Partner::where($type === 'faktur_jual' ? 'is_customer' : 'is_vendor', true)->first();
        $p->update(['npwp' => '0098765432109000']);

        return DocumentService::submit(DocumentService::create($type, ['partner_id' => $p->id, 'date' => now()], [
            ['description' => 'Jasa pelatihan barista', 'qty' => 2, 'price' => $price, 'tax_id' => Tax::where('code', 'PPN')->value('id')],
        ]));
    }

    public function test_sso_masuk_dengan_akun_kantor(): void
    {
        auth()->logout();
        config(['sso.oidc' => ['label' => 'Kantor', 'issuer' => 'https://sso.contoh.test', 'id' => 'erp', 'secret' => 'rahasia', 'trust_email' => false]]);
        $claims = [];
        Http::fake([
            'sso.contoh.test/.well-known/*' => Http::response(['issuer' => 'https://sso.contoh.test', 'authorization_endpoint' => 'https://sso.contoh.test/auth', 'token_endpoint' => 'https://sso.contoh.test/token']),
            'sso.contoh.test/token' => function (Request $r) use (&$claims) {
                $this->assertNotEmpty($r['code_verifier']);

                return Http::response(['id_token' => 'x.'.rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=').'.y']);
            },
        ]);
        $this->get('/app/login')->assertSee('Kantor');
        $masuk = function (array $over = []) use (&$claims) {
            $to = $this->get('/masuk/oidc')->assertRedirect()->headers->get('Location');
            parse_str(parse_url($to, PHP_URL_QUERY), $q);
            $claims = $over + ['iss' => 'https://sso.contoh.test', 'aud' => 'erp', 'sub' => 'abc-1', 'exp' => time() + 300, 'iat' => time(), 'nonce' => $q['nonce'], 'email' => 'Sales@demo.test', 'email_verified' => true];

            return $this->get('/masuk/oidc/kembali?code=1&state='.$q['state']);
        };
        $masuk(['nonce' => 'palsu'])->assertRedirect('/app/login');
        $masuk(['aud' => 'lain'])->assertRedirect('/app/login');
        $masuk(['email_verified' => false])->assertRedirect('/app/login');
        $masuk(['email' => 'orang@luar.test'])->assertRedirect('/app/login');
        $this->assertGuest();
        $this->get('/masuk/oidc/kembali?code=1&state=salah')->assertRedirect('/app/login');
        $masuk()->assertRedirect('/app');
        $this->assertAuthenticatedAs(User::where('email', 'sales@demo.test')->first());
        $this->assertSame(1, UserIdentity::where('subject', 'abc-1')->count());
        $this->get('/masuk/google')->assertNotFound();
    }

    public function test_marketplace_tiktok_tanda_tangan_pesanan_dan_stok(): void
    {
        $this->assertSame('b596b73e0cc6de07ac26f036364178ab16b0a907af13d43f0a0cd2345f582dc8', Tiktok::sign('e59af819cc', '/authorization/202309/shops', ['app_key' => '29a39d', 'timestamp' => '1623812664']));
        $this->atur(['market.tiktok' => ['id' => 'app', 'key' => 'rahasia', 'service' => '99']]);
        $p = Product::where('type', 'stok')->where('qty_on_hand', '>', 5)->where('track_by', '!=', 'serial')->where('is_active', true)->first() ?? Product::where('type', 'stok')->where('qty_on_hand', '>', 5)->first();
        $order = fn (string $id, string $status) => ['id' => $id, 'status' => $status, 'create_time' => now()->subHour()->timestamp, 'buyer_nickname' => 'pembeli', 'payment' => ['shipping_fee' => '9000'], 'recipient_address' => ['full_address' => 'Jl. Uji 1'],
            'line_items' => [['sku_id' => '1', 'seller_sku' => $p->sku, 'product_name' => $p->name, 'original_price' => '50000', 'seller_discount' => '5000', 'sale_price' => '40000'], ['sku_id' => '1', 'seller_sku' => $p->sku, 'product_name' => $p->name, 'original_price' => '50000', 'seller_discount' => '5000', 'sale_price' => '40000']]];
        $orders = [$order('576001', 'AWAITING_SHIPMENT'), $order('576002', 'UNPAID')];
        $sent = [];
        Http::fake([
            'auth.tiktok-shops.com/*' => Http::response(['code' => 0, 'data' => ['access_token' => 'tok', 'refresh_token' => 'ref', 'access_token_expire_in' => now()->addDay()->timestamp, 'refresh_token_expire_in' => now()->addYear()->timestamp]]),
            '*/authorization/202309/shops*' => Http::response(['code' => 0, 'data' => ['shops' => [['id' => '7001', 'name' => 'Toko Kopi', 'cipher' => 'CIP']]]]),
            '*/orders/search*' => function (Request $r) use (&$orders) {
                parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
                $this->assertSame('CIP', $q['shop_cipher']);
                $this->assertSame('tok', $r->header('x-tts-access-token')[0]);
                $this->assertSame(Tiktok::sign('rahasia', '/order/202309/orders/search', $q, $r->body()), $q['sign']);

                return Http::response(['code' => 0, 'data' => ['orders' => $orders]]);
            },
            '*/products/search*' => Http::response(['code' => 0, 'data' => ['products' => [['id' => '10', 'title' => 'Kopi', 'skus' => [['id' => '11', 'seller_sku' => $p->sku, 'inventory' => [['warehouse_id' => 'W1']]]]]]]]),
            '*/inventory/update*' => function (Request $r) use (&$sent) {
                $sent[] = $r->data()['skus'][0]['inventory'][0];

                return Http::response(['code' => 0, 'data' => []]);
            },
        ]);
        $this->assertSame(1, MarketplaceSync::connect('tiktok', ['code' => 'abc']));
        $shop = MarketplaceShop::first();
        $this->assertSame('tok', $shop->access_token);
        $this->assertNotSame('tok', $shop->getRawOriginal('access_token'), 'Token disimpan terenkripsi');

        $r = MarketplaceSync::pullOrders($shop);
        $this->assertSame([], $r['gagal']);
        $this->assertSame(1, $r['masuk']);
        $doc = Document::where('marketplace_no', '576001')->first() ?? Document::where('reference', 'like', '%576001%')->firstOrFail();
        $this->assertEquals(2, $doc->lines->firstWhere('product_id', $p->id)->qty);
        $this->assertSame(0, MarketplaceSync::pullOrders($shop->refresh())['masuk'], 'Pesanan yang sama tidak masuk dua kali');
        $orders = [$order('576001', 'CANCELLED')];
        $this->assertSame(1, MarketplaceSync::pullOrders($shop->refresh())['batal']);
        $this->assertSame('batal', $doc->refresh()->status);

        $this->assertSame(['barang' => 1, 'cocok' => 1], MarketplaceSync::syncItems($shop));
        $this->assertSame(1, MarketplaceSync::pushStock($shop)['terkirim']);
        $this->assertSame(0, MarketplaceSync::pushStock($shop)['terkirim'], 'Jumlah yang sama tidak dikirim ulang');
        $this->assertSame(['warehouse_id' => 'W1', 'quantity' => MarketplaceSync::sellable($p->refresh(), $shop->warehouse_id)], $sent[0]);
    }

    public function test_marketplace_shopee_dan_lazada(): void
    {
        $this->atur(['market.shopee' => ['id' => '123', 'key' => 'k'], 'market.lazada' => ['id' => 'lz', 'key' => 'k']]);
        $p = Product::where('type', 'stok')->where('qty_on_hand', '>', 5)->first();
        Http::fake([
            '*/auth/token/get*' => Http::response(['access_token' => 'a', 'refresh_token' => 'r', 'expire_in' => 14400, 'error' => '']),
            '*/auth/access_token/get*' => Http::response(['access_token' => 'a2', 'refresh_token' => 'r2', 'expire_in' => 14400, 'error' => '']),
            '*/get_order_list*' => Http::response(['error' => '', 'response' => ['more' => false, 'order_list' => [['order_sn' => 'SP1']]]]),
            '*/get_order_detail*' => Http::response(['error' => '', 'response' => ['order_list' => [['order_sn' => 'SP1', 'order_status' => 'READY_TO_SHIP', 'create_time' => time(), 'estimated_shipping_fee' => 0, 'item_list' => [['item_sku' => $p->sku, 'item_name' => $p->name, 'model_quantity_purchased' => 1, 'model_discounted_price' => 30000]]]]]]),
            '*/update_stock*' => Http::response(['error' => '', 'response' => ['failure_list' => [['model_id' => 0, 'failed_reason' => 'barang terkunci']]]]),
            'auth.lazada.com/*' => Http::response(['code' => '0', 'access_token' => 'l', 'refresh_token' => 'lr', 'expires_in' => 604800, 'refresh_expires_in' => 2592000, 'account' => 'toko@uji', 'country_user_info' => [['country' => 'id', 'seller_id' => '55']]]),
            '*/orders/get*' => Http::response(['code' => '0', 'data' => ['orders' => [['order_id' => 9, 'order_number' => 900, 'statuses' => ['pending'], 'created_at' => now()->format('Y-m-d H:i:s O'), 'shipping_fee' => 0]]]]),
            '*/orders/items/get*' => Http::response(['code' => '0', 'data' => [['order_id' => 9, 'order_items' => [['sku' => $p->sku, 'name' => $p->name, 'item_price' => 45000, 'status' => 'pending']]]]]),
        ]);
        MarketplaceSync::connect('shopee', ['code' => 'x', 'shop_id' => '77']);
        MarketplaceSync::connect('lazada', ['code' => 'x']);
        $shopee = MarketplaceShop::where('platform', 'shopee')->first();
        $shopee->update(['expires_at' => now()->subMinute()]);
        $this->assertSame(1, MarketplaceSync::pullOrders($shopee)['masuk']);
        $this->assertSame('r2', $shopee->refresh()->refresh_token, 'Token yang habis diperbarui dulu');
        $lazada = MarketplaceShop::where('platform', 'lazada')->first();
        $this->assertSame('55', $lazada->external_id);
        $this->assertSame(1, MarketplaceSync::pullOrders($lazada)['masuk']);
        MarketplaceItem::create(['marketplace_shop_id' => $shopee->id, 'item_id' => '1', 'variant_id' => '0', 'product_id' => $p->id, 'sku' => $p->sku]);
        $this->assertSame(['terkirim' => 0, 'gagal' => 1], MarketplaceSync::pushStock($shopee));
        $this->assertStringContainsString('barang terkunci', MarketplaceItem::first()->error);
    }

    public function test_mutasi_bank_dari_moota_dan_mt940(): void
    {
        $bank = Account::where('subtype', 'bank')->first();
        $link = BankLink::create(['account_id' => $bank->id, 'external_id' => 'bnk1', 'label' => 'BCA']);
        $this->atur(['bank.moota' => ['token' => 't', 'secret' => 's3']]);
        $row = ['mutation_id' => 'm1', 'bank_id' => 'bnk1', 'date' => now()->format('Y-m-d').' 10:00:00', 'description' => 'TRSF MASUK', 'amount' => '777123.00', 'type' => 'CR', 'balance' => '1000000'];
        Http::fake(['app.moota.co/api/v2/mutation*' => Http::response(['last_page' => 1, 'data' => [$row, ['mutation_id' => 'm2', 'type' => 'DB', 'amount' => '5000.00'] + $row]])]);
        $this->assertSame(2, BankFeedService::pull($link)['baru']);
        $this->assertSame(0, BankFeedService::pull($link->refresh())['baru']);
        $this->assertEquals([777123, -5000], BankStatement::whereIn('reference', ['m1', 'm2'])->orderBy('reference')->pluck('amount')->all());

        $body = json_encode([['mutation_id' => 'm3', 'amount' => 88000] + $row]);
        $kirim = fn (string $sign) => $this->call('POST', '/webhook/bank/'.$this->c->slug, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_SIGNATURE' => $sign], $body);
        $kirim('salah')->assertForbidden();
        $kirim(hash_hmac('sha256', $body, 's3'))->assertOk();
        Tenant::set($this->c);
        $this->assertTrue(BankStatement::where('reference', 'm3')->exists());

        $file = tempnam(sys_get_temp_dir(), 'mt');
        file_put_contents($file, ":20:STMT\n:25:1234567890\n:28C:1/1\n:60F:C261201IDR1000000,00\n:61:2612021202C250000,00NTRFINV001//B1\n:86:SETORAN TUNAI\nCABANG KOTA\n:61:2612031203D75000,50NCHGNONREF\n:86:BIAYA ADMIN\n:62F:C261203IDR1174999,50\n-}");
        $r = AccountingService::importStatement($bank->id, $file);
        $this->assertSame(2, $r['baru']);
        $this->assertEquals(-75000.5, BankStatement::where('description', 'BIAYA ADMIN')->value('amount'));
        $this->assertSame('SETORAN TUNAI CABANG KOTA', BankStatement::where('amount', 250000)->latest('id')->value('description'));
        $this->assertSame(0, AccountingService::importStatement($bank->id, $file)['baru']);
        unlink($file);
    }

    public function test_efaktur_lewat_klikpajak(): void
    {
        $doc = $this->faktur();
        $this->assertThrows(fn () => MekariService::submitTax($doc), BizException::class);
        $this->atur(['mekari' => ['id' => 'ID', 'secret' => 'RHS']]);
        $state = 'IN_PROGRESS';
        Http::fake(function (Request $r) use (&$state, $doc) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $this->assertStringStartsWith('https://sandbox-api.mekari.com/', $r->url());
            $this->assertSame(MekariService::sign('ID', 'RHS', $r->method(), $path, $r->header('Date')[0]), $r->header('Authorization')[0]);
            $this->assertSame('SHA-256='.base64_encode(hash('sha256', $r->body(), true)), $r->header('Digest')[0]);
            if ($r->method() === 'POST') {
                $this->assertSame($doc->number, $r['client_reference_id']);
                $this->assertEquals([2000000, 1833333.33, 220000], [$r['total_tax_base'], $r['total_other_tax_base'], $r['total_vat']]);
                $this->assertSame('0098765432109000000000', $r['customer']['nitku']);

                return Http::response(['data' => ['id' => 4242, 'approval_status' => 'DRAFT', 'invoice_status' => 'NORMAL']]);
            }

            return Http::response(['data' => ['id' => 4242, 'approval_status' => $state, 'invoice_status' => str_ends_with($path, '/cancel') ? 'CANCELLED' : 'NORMAL', 'document_number' => $state === 'APPROVED' ? '04002600012345678' : null]]);
        });
        MekariService::submitTax($doc);
        $this->assertSame(['4242', 'diproses'], [$doc->refresh()->tax_external_id, $doc->tax_status]);
        $state = 'APPROVED';
        $this->assertSame(1, MekariService::poll());
        $this->assertSame(['disetujui', '04002600012345678'], [$doc->refresh()->tax_status, $doc->tax_number]);
        MekariService::cancelTax($doc);
        $this->assertSame('batal', $doc->refresh()->tax_status);
    }

    public function test_tanda_tangan_tersertifikasi_dan_emeterai(): void
    {
        $k = Contract::create(['title' => 'Sewa mesin', 'terms' => "Pasal 1\nPara pihak sepakat.", 'value' => 5000000, 'partner_id' => Partner::value('id')]);
        $this->atur(['mekari' => ['id' => 'ID', 'secret' => 'RHS']]);
        $done = false;
        $sent = [];
        Http::fake(function (Request $r) use (&$done, &$sent) {
            if ($r->method() === 'POST') {
                $sent[basename($r->url())] = $r->data();
                $this->assertStringStartsWith('%PDF', base64_decode($r['doc']));

                return Http::response(['data' => ['id' => 'dok-'.count($sent), 'type' => 'document']]);
            }
            if (str_ends_with($r->url(), '/download')) {
                return Http::response("%PDF-1.7\n/Type /Page \n/Type /Page \n/Type /Pages", 200, ['Content-Type' => 'application/pdf']);
            }

            return Http::response(['data' => ['id' => 'x', 'attributes' => ['signing_status' => $done ? 'completed' : 'in_progress', 'stamping_status' => $done ? 'success' : 'pending']]]);
        });
        $m = MekariService::send($k, ['cara' => 'meterai']);
        $this->assertSame('meterai', $sent['stamp']['annotations'][0]['type_of']);
        $this->assertSame(2, $sent['stamp']['annotations'][0]['page'], 'Meterai ditempel di lembar tanda tangan');
        // Kiriman balik tidak dipercaya: selama Mekari bilang belum, statusnya tetap menunggu.
        $this->postJson('/webhook/mekari/'.$m->token, ['data' => ['attributes' => ['stamping_status' => 'success']]])->assertOk();
        Tenant::set($this->c);
        $this->assertSame('menunggu', $m->refresh()->status);
        $done = true;
        $this->postJson('/webhook/mekari/'.$m->token)->assertOk();
        Tenant::set($this->c);
        $this->assertSame('ditandatangani', $m->refresh()->status);
        $this->get(route('berkas.ttd', $m))->assertOk()->assertHeader('content-type', 'application/pdf');

        $s = MekariService::send($k, ['cara' => 'psre', 'nama' => 'Budi', 'email' => 'budi@contoh.test']);
        $this->assertStringContainsString('/Type /Pages', base64_decode($sent['request_psre_sign']['doc']), 'Berkas bermeterai yang dikirim untuk ditandatangani');
        $this->assertSame('budi@contoh.test', $sent['request_psre_sign']['signers'][0]['email']);
        MekariService::poll();
        $this->assertSame('ditandatangani', $s->refresh()->status);
        $this->assertSame('aktif', $k->refresh()->status);
        $this->assertSame(2, SignRequest::whereNotNull('file')->count());
    }

    public function test_pdf_disegel_dengan_sertifikat(): void
    {
        $ca = openssl_pkey_new(['private_key_bits' => 2048]);
        $caCert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Penerbit Uji'], $ca, ['digest_alg' => 'sha256']), null, $ca, 30, ['digest_alg' => 'sha256']);
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'PT Kopi Nusantara Jaya'], $key, ['digest_alg' => 'sha256']), $caCert, $ca, 30, ['digest_alg' => 'sha256'], 77);
        openssl_x509_export($caCert, $caPem);
        openssl_pkcs12_export($cert, $p12, $key, 'rahasia', ['extracerts' => [$caPem]]);
        Storage::disk('local')->put('impor/segel.p12', $p12);
        $simpan = fn (string $pass) => CompanyForm::save($this->c, ['s' => ['seal' => ['password' => $pass]], 'sertifikat' => 'impor/segel.p12']);
        $this->assertThrows(fn () => $simpan('salah'), BizException::class);
        Storage::disk('local')->put('impor/segel.p12', $p12);
        $simpan('rahasia');
        $this->c->refresh();
        $this->assertStringContainsString('Penerbit Uji', Pdf::certificateInfo());
        Storage::disk('local')->assertMissing('impor/segel.p12');

        $pdf = $this->get(route('cetak.dokumen', $this->faktur()))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#/ByteRange \[ 0 (\d+) (\d+) (\d+)#', $pdf, $m));
        $this->assertSame(strlen($pdf), $m[2] + $m[3], 'Segel mencakup seluruh berkas');
        $dir = sys_get_temp_dir().'/segel-'.uniqid();
        mkdir($dir);
        file_put_contents("$dir/isi", substr($pdf, 0, (int) $m[1]).substr($pdf, (int) $m[2]));
        file_put_contents("$dir/ca", $caPem);
        $der = hex2bin(substr($pdf, $m[1] + 1, $m[2] - $m[1] - 2));
        file_put_contents("$dir/ttd", substr($der, 0, 4 + unpack('n', substr($der, 2, 2))[1]));
        $sah = fn () => openssl_cms_verify("$dir/isi", OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, null, ["$dir/ca"], null, null, null, "$dir/ttd", OPENSSL_ENCODING_DER);
        $this->assertTrue($sah(), (string) openssl_error_string());
        file_put_contents("$dir/isi", 'x', FILE_APPEND);
        $this->assertFalse($sah(), 'Perubahan isi ketahuan');
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }

    public function test_bukti_potong_dari_pembayaran_dan_xml_coretax(): void
    {
        $bill = $this->faktur('faktur_beli', 5_000_000);
        $cash = Account::where('subtype', 'bank')->value('id');
        $pay = PaymentService::create(['type' => 'bayar', 'partner_id' => $bill->partner_id, 'account_id' => $cash, 'amount' => $bill->total, 'withholding' => 200000, 'tax_object_code' => '24-104-03'], [$bill->id => $bill->total]);
        if ($pay->status === 'menunggu') {
            $pay = PaymentService::post($pay);
        }
        $slip = TaxSlip::where('payment_id', $pay->id)->firstOrFail();
        $this->assertEquals(['unifikasi', 10_000_000, 2, 200000], [$slip->kind, $slip->base, $slip->rate, $slip->amount]);
        $x = $this->xml(TaxSlipService::export([$slip], 'unifikasi'));
        $this->assertSame('BpuBulk', $x->getName());
        $this->assertSame(['0098765432109000', '0098765432109000000000', '24-104-03', '10000000', '2', '0012345678901000000000'], array_map('strval', [$x->ListOfBpu->Bpu->CounterpartTin, $x->ListOfBpu->Bpu->IDPlaceOfBusinessActivityOfIncomeRecipient, $x->ListOfBpu->Bpu->TaxObjectCode, $x->ListOfBpu->Bpu->TaxBase, $x->ListOfBpu->Bpu->Rate, $x->ListOfBpu->Bpu->IDPlaceOfBusinessActivity]));
        $this->assertThrows(fn () => TaxSlipService::export([$slip], 'pph21'), BizException::class);
        PaymentService::cancel($pay->refresh());
        $this->assertSame('batal', $slip->refresh()->status, 'Yang sudah diekspor ditandai batal, bukan dihapus');

        $dok = TaxSlip::create(['kind' => 'pph21', 'date' => now(), 'partner_id' => $bill->partner_id, 'object_code' => '21-100-07', 'base' => 4000000, 'deemed' => 50, 'rate' => 5, 'amount' => 100000, 'document_number' => 'INV-1']);
        $b = $this->xml(TaxSlipService::export([$dok], 'pph21'))->ListOfBp21->Bp21;
        $this->assertSame(['50', '5', 'TK/0'], [(string) $b->Deemed, (string) $b->Rate, (string) $b->StatusTaxExemption]);

        $bill->update(['tax_number' => '04002500000348920']);
        $retur = DocumentService::submit(DocumentService::convert($bill->refresh(), 'retur_beli'));
        $r = $this->xml(CoretaxService::returns(collect([$retur])))->InputReturnDataList->InputReturnData;
        $this->assertSame(['04002500000348920', '10000000', '9166666.67', '1100000'], array_map('strval', [$r->TransactionDocumentData->InvoiceNumber, $r->TransactionDocumentData->ReturnTaxBase, $r->TransactionDocumentData->ReturnOtherTaxBase, $r->TransactionDocumentData->ReturnVAT]));
    }

    public function test_xml_coretax_gaji_bulanan_dan_a1(): void
    {
        Employee::all()->each(fn ($e, $i) => $e->update(['nik' => '35780101010'.str_pad($i + 1, 5, '0', STR_PAD_LEFT)]));
        $run = fn (string $period) => tap(PayrollRun::where('period', $period)->where('kind', 'bulanan')->first() ?? PayrollRun::create(['name' => 'Gaji '.$period, 'period' => $period, 'kind' => 'bulanan', 'date' => Carbon::parse($period.'-25')]), function ($r) {
            if ($r->status === 'draft') {
                PayrollService::calculate($r);
                PayrollService::post($r->refresh());
            }
        });
        $year = now()->subYear()->year;
        Employee::query()->update(['joined_at' => ($year - 1).'-01-01']);
        $nov = $run("$year-11")->refresh();
        $des = $run("$year-12")->refresh();
        $x = $this->xml(CoretaxService::monthly("$year-11"))->ListOfMmPayroll;
        $this->assertCount($nov->payslips()->count(), $x->MmPayroll);
        $this->assertSame('21-100-01', (string) $x->MmPayroll[0]->TaxObjectCode);
        $this->assertSame("$year-11-30", (string) $x->MmPayroll[0]->WithholdingDate);
        $this->assertThrows(fn () => CoretaxService::monthly("$year-12"), BizException::class);
        $a = $this->xml(CoretaxService::yearly("$year-12"))->ListOfA1;
        $this->assertCount($des->payslips()->count(), $a->A1);
        $nik = (string) $a->A1[0]->CounterpartTin;
        $id = Employee::where('nik', $nik)->value('id');
        $gross = $nov->payslips()->where('employee_id', $id)->sum('taxable') + $des->payslips()->where('employee_id', $id)->sum('taxable');
        $this->assertEqualsWithDelta($gross, (float) $a->A1[0]->SalaryPensionJhtTht + (float) $a->A1[0]->OtherBenefit + (float) $a->A1[0]->InsurancePaidByEmployer + (float) $a->A1[0]->TantiemBonusThr, 3);
        $this->get(route('cetak.slip-semua', $des))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_whatsapp_cloud_memakai_template(): void
    {
        $this->atur(['whatsapp' => ['driver' => 'cloud', 'token' => 't', 'phone_id' => '55', 'template' => 'pemberitahuan']]);
        $body = null;
        Http::fake(['graph.facebook.com/*' => function (Request $r) use (&$body) {
            $body = $r->data();

            return Http::response(['messages' => [['id' => 'w1']]]);
        }]);
        $m = OutboxMessage::create(['channel' => 'whatsapp', 'recipient' => '0812-3456-789', 'body' => "Yth. Budi,\n\nTagihan Anda jatuh tempo.\nTerima kasih."]);
        SendOutbox::dispatchSync($m->id);
        $this->assertSame('terkirim', $m->refresh()->status, (string) $m->error);
        $this->assertSame(['628123456789', 'template'], [$body['to'], $body['type']]);
        $this->assertSame('Yth. Budi, | Tagihan Anda jatuh tempo. | Terima kasih.', $body['template']['components'][0]['parameters'][0]['text']);
        $this->assertSame('id', $body['template']['language']['code']);
    }
}
