<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Filament\Pages\Crm\KotakMasuk;
use App\Filament\Pages\Laporan\Agen;
use App\Models\Activity;
use App\Models\AgentTask;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Document;
use App\Models\MarketplaceShop;
use App\Models\OutboxMessage;
use App\Models\Partner;
use App\Models\Role;
use App\Models\User;
use App\Services\AgentService;
use App\Services\DocumentService;
use App\Services\InboxService;
use App\Services\MarketplaceSync;
use App\Support\Tenant;
use Filament\Facades\Filament;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\ErpTestCase;

/** Kotak masuk semua saluran, Blibli, dan agen AI. Layanan luarnya ditiru sesuai dokumentasi resminya. */
class KotakMasukAgenTest extends ErpTestCase
{
    protected array $kirim = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setTenant($this->company);
        Storage::fake('local');
    }

    protected function atur(array $s): void
    {
        $this->company->saveSettings($s);
        Tenant::set($this->company->refresh());
    }

    /** Jawaban Claude berurutan; permintaan yang dikirim tersimpan di $this->kirim. */
    protected function claude(array ...$answers): void
    {
        $this->atur(['ai.key' => 'kunci-uji']);
        $stack = HandlerStack::create(new MockHandler(array_map(fn ($a) => new Response(200, ['Content-Type' => 'application/json'], json_encode($a + ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 100, 'output_tokens' => 20]])), $answers)));
        $this->kirim = [];
        $stack->push(Middleware::history($this->kirim));
        app()->instance('ai.http', new Guzzle(['handler' => $stack]));
    }

    protected function body(int $i): array
    {
        return json_decode((string) $this->kirim[$i]['request']->getBody(), true);
    }

    protected function teks(array|string $t): array
    {
        return ['content' => [['type' => 'text', 'text' => is_array($t) ? json_encode($t) : $t]]];
    }

    protected function baca(array $a = []): array
    {
        return array_replace_recursive(['sesuai' => true, 'mitra' => ['nama' => 'PT. Kertas Jaya', 'npwp' => null, 'email' => null, 'telepon' => null, 'rekening' => null], 'nomor' => 'KJ-77', 'nomor_pesanan' => null, 'tanggal' => '2026-12-01', 'jatuh_tempo' => '2026-12-31', 'harga_termasuk_pajak' => false, 'potongan' => null, 'ongkir' => null, 'pajak' => 55000, 'total' => 555000,
            'baris' => [['kode' => 'KRT-A4', 'uraian' => 'Kertas A4 80gr', 'jumlah' => 10, 'satuan' => 'rim', 'harga' => 50000, 'diskon_persen' => null, 'kena_pajak' => true]], 'catatan' => null, 'keraguan' => []], $a);
    }

    public function test_whatsapp_masuk_dibalas_dan_ditolak_bila_palsu(): void
    {
        $this->atur(['whatsapp.driver' => 'cloud', 'whatsapp.token' => 'tok', 'whatsapp.phone_id' => '111', 'whatsapp.secret' => 'rahasia']);
        $p = Partner::create(['name' => 'Ibu Sari', 'is_customer' => true, 'whatsapp' => '0812-3456-7890']);
        $slug = $this->company->slug;
        $this->get("/webhook/whatsapp/$slug?hub_mode=subscribe&hub_challenge=42&hub_verify_token=".InboxService::hook())->assertOk()->assertSee('42');
        $this->get("/webhook/whatsapp/$slug?hub_mode=subscribe&hub_challenge=42&hub_verify_token=salah")->assertForbidden();
        $isi = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '1', 'changes' => [['field' => 'messages', 'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => '111'], 'contacts' => [['profile' => ['name' => 'Sari'], 'wa_id' => '6281234567890']],
            'messages' => [['from' => '6281234567890', 'id' => 'wamid.1', 'timestamp' => (string) now()->timestamp, 'type' => 'text', 'text' => ['body' => 'Barang saya sudah dikirim?']], ['from' => '6281234567890', 'id' => 'wamid.2', 'timestamp' => (string) now()->timestamp, 'type' => 'image', 'image' => ['id' => '99', 'mime_type' => 'image/png', 'caption' => 'Ini notanya']]]]]]]]]);
        Http::fake(['graph.facebook.com/v26.0/99' => Http::response(['url' => 'https://lookaside.fbsbx.com/x']), 'lookaside.fbsbx.com/*' => Http::response('isi-gambar'), 'graph.facebook.com/v26.0/111/messages' => Http::response(['messages' => [['id' => 'wamid.balas']]])]);
        $post = fn ($sig) => $this->call('POST', "/webhook/whatsapp/$slug", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $sig], $isi);
        $post('sha256=palsu')->assertForbidden();
        $this->assertSame(0, Conversation::count());
        $post('sha256='.hash_hmac('sha256', $isi, 'rahasia'))->assertOk();
        $post('sha256='.hash_hmac('sha256', $isi, 'rahasia'))->assertOk();
        Tenant::set($this->company->refresh());
        $c = Conversation::sole();
        $this->assertSame([$p->id, 2, 'Sari'], [$c->partner_id, $c->unread, $c->name]);
        $this->assertSame(2, $c->messages()->count(), 'Kiriman ulang tidak menggandakan pesan.');
        Storage::disk('local')->assertExists($c->messages()->latest('id')->first()->file);

        Livewire::test(KotakMasuk::class)->call('pilih', $c->id)->assertSee('Barang saya sudah dikirim?')->set('balasan', 'Sudah, resinya menyusul.')->call('kirim')->assertHasNoErrors()->assertSet('balasan', '');
        $m = ConversationMessage::where('direction', 'keluar')->sole();
        $this->assertSame(['terkirim', 'wamid.balas'], [$m->status, $m->external_id]);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/111/messages') && $r['to'] === '6281234567890' && $r['text']['body'] === 'Sudah, resinya menyusul.');
        InboxService::fromWhatsapp(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '111'], 'statuses' => [['id' => 'wamid.balas', 'status' => 'read']]]]]]]]);
        $this->assertSame('dibaca', $m->refresh()->status);

        $c->refresh()->update(['last_in_at' => now()->subHours(25)]);
        $this->expectException(BizException::class);
        InboxService::reply($c, 'Terlambat');
    }

    public function test_fonnte_dan_obrolan_situs(): void
    {
        $this->atur(['whatsapp.driver' => 'fonnte', 'whatsapp.token' => 'tok', 'inbox.site.on' => true]);
        $slug = $this->company->slug;
        $this->postJson("/webhook/fonnte/$slug/salah", ['sender' => '628111', 'message' => 'x'])->assertNotFound();
        $this->postJson("/webhook/fonnte/$slug/".InboxService::hook(), ['sender' => '6281110001111', 'message' => 'Halo', 'name' => 'Budi', 'inboxid' => 5])->assertOk();
        $this->postJson("/webhook/fonnte/$slug/".InboxService::hook(), ['sender' => '120363@g.us', 'member' => '6281', 'message' => 'Grup', 'inboxid' => 6])->assertOk();
        Tenant::set($this->company->refresh());
        $this->assertSame('Budi', Conversation::where('channel', 'whatsapp')->sole()->name);

        $k = str_repeat('ab', 24);
        $this->get("/chat/$slug")->assertOk()->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By', false);
        $this->postJson("/chat/$slug/kirim", ['kunci' => 'pendek', 'teks' => 'x'])->assertStatus(422);
        $this->postJson("/chat/$slug/kirim", ['kunci' => $k, 'nama' => 'Tamu', 'teks' => '<b>Buka jam berapa?</b>'])->assertOk();
        Tenant::set($this->company->refresh());
        $c = Conversation::where('channel', 'situs')->sole();
        InboxService::note($c, 'Jangan terlihat tamu');
        InboxService::reply($c, 'Jam 8 pagi.');
        $this->getJson("/chat/$slug/pesan?kunci=$k")->assertOk()->assertJsonCount(2)->assertJsonPath('1.teks', 'Jam 8 pagi.');
        $this->getJson("/chat/$slug/pesan?kunci=".str_repeat('cd', 24))->assertOk()->assertJsonCount(0);
        Tenant::set($this->company->refresh());
        Livewire::test(KotakMasuk::class)->call('pilih', $c->id)->assertSee('<b>Buka jam berapa?</b>')->callAction('tiket')->callAction('prospek')->assertHasNoActionErrors();
        $this->assertDatabaseHas('tickets', ['channel' => 'situs', 'contact_name' => 'Tamu']);
        $this->atur(['inbox.site.on' => false]);
        $this->get("/chat/$slug")->assertNotFound();
    }

    public function test_blibli_pesanan_stok_dan_kunci_salah(): void
    {
        $this->atur(['market.blibli.id' => 'cid', 'market.blibli.key' => 'ckey', 'market.blibli.sign' => 'skey', 'market.blibli.sandbox' => true]);
        $p = $this->product(['sku' => 'TAS-1', 'sale_price' => 150000]);
        $this->stock($p, 10, 50000);
        $item = fn ($id, $status, $qty) => ['order' => ['id' => $id, 'itemId' => $id.'1', 'itemStatus' => $status, 'quantity' => $qty, 'date' => now()->getTimestampMs(), 'customerFullName' => 'Dewi'], 'product' => ['blibliSku' => 'BLI-1-00001', 'sellerSku' => 'TAS-1', 'itemName' => 'Tas', 'price' => 150000, 'finalPrice' => 140000]];
        $salah = true;
        Http::fake(function (Request $r) use (&$salah, $item) {
            if ($salah) {
                return Http::response(['success' => false, 'errorMessage' => 'Unauthorized'], 401);
            }
            $status = $r['filter']['orderItemStatuses'][0] ?? null;

            return match (true) {
                str_contains($r->url(), '/orders/packages/filter') => Http::response(['content' => $r['paging']['page'] ? [] : ($status === 'FP' ? [['packageId' => 'P1', 'orderItems' => [$item('12001', 'FP', 2)]]] : [])]),
                str_contains($r->url(), '/products/filter') => Http::response(['content' => [['blibliSku' => 'BLI-1-00001', 'sellerSku' => 'TAS-1', 'itemName' => 'Tas']]]),
                str_contains($r->url(), '/stock') => Http::response('', 204),
            };
        });
        try {
            MarketplaceSync::connectBlibli('Toko Tas', 'TOT-1', 'a@contoh.test', 'kunci-toko');
            $this->fail('Kunci yang salah seharusnya ditolak.');
        } catch (BizException $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
            $this->assertSame(0, MarketplaceShop::count());
        }
        $salah = false;
        $s = MarketplaceSync::connectBlibli('Toko Tas', 'TOT-1', 'a@contoh.test', 'kunci-toko');
        MarketplaceSync::syncItems($s);
        $this->assertSame(1, MarketplaceSync::pullOrders($s)['masuk']);
        $this->assertSame(0, MarketplaceSync::pullOrders($s)['masuk']);
        $d = Document::where('reference', '12001')->firstOrFail();
        $this->assertEqualsWithDelta(280000, $d->subtotal + ($d->tax_inclusive ? $d->tax_total : 0), 1);
        MarketplaceSync::pushStock($s);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_starts_with($r->url(), 'https://seller-api-preprod.gdn-app.com/v2/proxy/seller/v1/products/BLI-1-00001/stock') && isset($r['availableStock']) && $r->hasHeader('Api-Seller-Key', 'kunci-toko') && $r->hasHeader('Signature'));
        $this->assertStringNotContainsString('kunci-toko', json_encode(DB::table('marketplace_shops')->first()));
    }

    public function test_obrolan_tiktok_dan_pemberitahuan(): void
    {
        $this->atur(['market.tiktok.id' => 'ak', 'market.tiktok.key' => 'as']);
        $s = MarketplaceShop::create(['platform' => 'tiktok', 'external_id' => '777', 'name' => 'Toko', 'access_token' => 't', 'refresh_token' => 'r', 'cipher' => 'c', 'expires_at' => now()->addDay(), 'pull_chats' => true]);
        $pesan = fn ($id, $role, $t) => ['id' => $id, 'type' => 'TEXT', 'content' => json_encode(['content' => $t]), 'create_time' => now()->timestamp, 'sender' => ['role' => $role, 'nickname' => $role === 'BUYER' ? 'rina' : 'cs']];
        Http::fake(['*/conversations/C1/messages*' => fn (Request $r) => $r->method() === 'POST' ? Http::response(['code' => 0, 'data' => ['message_id' => 'M9']]) : Http::response(['code' => 0, 'data' => ['messages' => [$pesan('M2', 'CUSTOMER_SERVICE', 'Ada kak'), $pesan('M1', 'BUYER', 'Ready kak?')]]]),
            '*/conversations*' => Http::response(['code' => 0, 'data' => ['conversations' => [['id' => 'C1', 'participants' => [['role' => 'BUYER', 'nickname' => 'rina']], 'latest_message' => ['create_time' => now()->timestamp]]]]])]);
        $this->assertSame(2, MarketplaceSync::pullChats($s));
        $c = Conversation::sole();
        $this->assertSame(['rina', 1, 'Ada kak'], [$c->name, $c->unread, $c->last_text]);
        InboxService::reply($c, 'Silakan dipesan');
        $this->assertDatabaseHas('conversation_messages', ['external_id' => 'M9', 'status' => 'terkirim']);

        $raw = json_encode(['type' => 14, 'shop_id' => '777', 'data' => ['conversation_id' => 'C1']]);
        $hit = fn ($sig) => $this->call('POST', '/webhook/marketplace/tiktok', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => $sig], $raw);
        $hit('salah')->assertUnauthorized();
        $hit(hash_hmac('sha256', 'ak'.$raw, 'as'))->assertOk();
    }

    public function test_agen_membaca_faktur_lalu_menunggu_persetujuan(): void
    {
        $v = Partner::create(['name' => 'Kertas Jaya, PT', 'is_vendor' => true, 'bank_number' => '123-456']);
        $p = $this->product(['sku' => 'KRT-A4', 'name' => 'Kertas HVS A4']);
        Storage::disk('local')->put('agen/f.pdf', '%PDF-1.4 uji');
        $this->claude($this->teks($this->baca(['mitra' => ['rekening' => '999 000'], 'baris' => [1 => ['kode' => null, 'uraian' => 'Tinta printer', 'jumlah' => 1, 'satuan' => null, 'harga' => 100000, 'diskon_persen' => null, 'kena_pajak' => false]]])));
        $t = AgentService::start('faktur', null, [['path' => 'agen/f.pdf', 'nama' => 'faktur.pdf', 'mime' => 'application/pdf']])->refresh();
        $this->assertSame('usulan', $t->status, (string) $t->error);
        $b = $this->body(0);
        $this->assertSame(['claude-opus-5-6', 'document', 'application/pdf', 'json_schema'], [$b['model'], $b['messages'][0]['content'][0]['type'], $b['messages'][0]['content'][0]['source']['media_type'], $b['output_config']['format']['type']]);
        $this->assertSame(0, Document::count(), 'Belum ada yang dibuat sebelum disetujui.');
        $u = $t->proposal['usulan'][0];
        $this->assertSame([$v->id, $p->id, null], [$u['partner_id'], $u['lines'][0]['product_id'], $u['lines'][1]['product_id']]);
        $w = implode(' ', $u['peringatan']);
        foreach (['Tinta printer', 'total yang tertulis', 'Nomor rekening'] as $x) {
            $this->assertStringContainsString($x, $w);
        }
        Livewire::test(Agen::class)->call('pilih', $t->id)->assertSee('Tinta printer')->assertSee('Nomor rekening di faktur berbeda')
            ->callAction('setujuDokumen', ['lines' => [['product_id' => $p->id, 'description' => 'Kertas', 'qty' => 10, 'price' => 50000, 'discount' => 0, 'tax_id' => $this->ppn()->id]]], ['ke' => 0])->assertHasNoActionErrors();
        $d = Document::sole();
        $this->assertSame(['faktur_beli', 'draft', 'KJ-77', $v->id], [$d->type, $d->status, $d->reference, $d->partner_id]);
        $this->assertEqualsWithDelta(555000, $d->total, 1);
        $this->assertSame(1, $d->attachments()->count());
        $this->assertSame('selesai', $t->refresh()->status);

        $this->claude($this->teks($this->baca()));
        $t2 = AgentService::start('faktur', 'teks faktur')->refresh();
        $this->assertStringContainsString('sudah pernah dicatat', implode(' ', $t2->proposal['usulan'][0]['peringatan']));
        $this->expectExceptionMessage('sudah pernah dicatat');
        AgentService::approve($t2, 0, $t2->proposal['usulan'][0]);
    }

    public function test_agen_memakai_alat_dan_hak_akses(): void
    {
        $c = Partner::create(['name' => 'Toko Maju', 'is_customer' => true, 'email' => 'maju@contoh.test']);
        $p = $this->product();
        $inv = DocumentService::submit(DocumentService::create('faktur_jual', ['partner_id' => $c->id, 'date' => now()->subDays(40), 'due_date' => now()->subDays(10)], [['product_id' => $this->product(['type' => 'jasa'])->id, 'qty' => 1, 'price' => 500000]]));
        $alat = fn (string $id, string $n, array $in) => ['type' => 'tool_use', 'id' => $id, 'name' => $n, 'input' => (object) $in];
        $this->claude(['stop_reason' => 'tool_use', 'content' => [$alat('a', 'tagihan_terlambat', ['sisi' => 'jual']), $alat('b', 'ringkasan', [])]],
            ['stop_reason' => 'tool_use', 'content' => [$alat('c', 'usul_pesan', ['mitra_id' => $c->id, 'saluran' => 'email', 'judul' => 'Tagihan', 'isi' => 'Mohon dibayar.']), $alat('d', 'usul_dokumen', ['jenis' => 'faktur_beli', 'baris' => []]), $alat('e', 'usul_tugas', ['judul' => 'Telepon Toko Maju', 'tanggal' => '2027-01-05', 'mitra_id' => $c->id]), $alat('f', 'usul_dokumen', ['jenis' => 'permintaan_beli', 'baris' => [['produk_id' => $p->id, 'jumlah' => 5]]])]],
            $this->teks('Satu pesan disiapkan.'));
        $t = AgentService::start('bebas', AgentService::PRESETS['tagih'])->refresh();
        $this->assertSame(['usulan', 'Satu pesan disiapkan.'], [$t->status, $t->notes], (string) $t->error);
        $hasil = $this->body(1)['messages'][2]['content'];
        $this->assertSame(['a', 'b'], array_column($hasil, 'tool_use_id'));
        $this->assertStringContainsString($inv->number, $hasil[0]['content']);
        $this->assertTrue($this->body(2)['messages'][4]['content'][1]['is_error']);
        $this->assertSame(['pesan', 'tugas', 'dokumen'], array_column($t->proposal['usulan'], 'jenis'));
        $this->assertSame(0, OutboxMessage::count());

        $page = Livewire::test(Agen::class)->call('pilih', $t->id);
        $page->callAction('setujuPesan', ['isi' => 'Mohon dibayar minggu ini.'], ['ke' => 0])->assertHasNoActionErrors();
        $this->assertSame('Mohon dibayar minggu ini.', OutboxMessage::sole()->body);
        $page->callAction('setujuTugas', [], ['ke' => 1])->assertHasNoActionErrors();
        $this->assertTrue(Activity::where('title', 'Telepon Toko Maju')->sole()->subject->is($c));
        $page->callAction('tolak', [], ['ke' => 2])->assertHasNoActionErrors();
        $this->assertSame(0, Document::where('type', 'permintaan_beli')->count());
        $this->assertSame('selesai', $t->refresh()->status);

        // Orang lain tanpa hak penjualan tidak bisa melihat atau menyetujuinya, dan alatnya ikut tertutup.
        $lain = User::factory()->create(['is_active' => true]);
        $lain->companies()->attach($this->company->id, ['role_id' => Role::where('name', 'Produksi')->value('id')]);
        $this->actingAs($lain);
        $this->assertFalse(AgentService::canSee($t));
        $this->claude(['stop_reason' => 'tool_use', 'content' => [$alat('a', 'tagihan_terlambat', ['sisi' => 'jual'])]], $this->teks('Tidak bisa.'));
        $x = AgentService::start('bebas', 'Tagihan?')->refresh();
        $this->assertSame('selesai', $x->status);
        $this->assertTrue($this->body(1)['messages'][2]['content'][0]['is_error']);
    }

    public function test_pesanan_dari_email_dan_layanan_menolak(): void
    {
        $c = Partner::create(['name' => 'Budi', 'is_customer' => true, 'email' => 'budi@contoh.test']);
        $p = $this->product(['name' => 'Meja Kayu Jati', 'sale_price' => 1000000]);
        $this->claude($this->teks($this->baca(['mitra' => ['nama' => 'Budi', 'email' => 'budi@contoh.test'], 'nomor' => null, 'pajak' => null, 'total' => null, 'baris' => [['kode' => null, 'uraian' => 'meja kayu jati', 'jumlah' => 2, 'harga' => null, 'kena_pajak' => false]]])));
        $m = InboxService::receive('email', 'budi@contoh.test', ['nama' => 'Budi', 'kontak' => 'budi@contoh.test'], ['id' => 'x@y', 'teks' => 'Pesan 2 meja kayu jati']);
        $this->assertNull(AgentService::fromMail($m->conversation->refresh(), 'Pesanan', 'Pesan 2 meja kayu jati', []), 'Mati secara bawaan.');
        $this->atur(['ai.auto_order' => true]);
        $t = AgentService::fromMail($m->conversation->refresh(), 'Pesanan', 'Pesan 2 meja kayu jati', [])->refresh();
        $u = $t->proposal['usulan'][0];
        $this->assertSame([$c->id, $p->id], [$u['partner_id'], $u['lines'][0]['product_id']]);
        $this->assertEqualsWithDelta(1000000, $u['lines'][0]['price'], 0.01);
        $d = AgentService::approve($t, 0, $u);
        $this->assertSame(['pesanan_jual', 'draft'], [$d->type, $d->status]);

        $this->claude(['stop_reason' => 'refusal', 'content' => []]);
        $g = AgentService::start('pesanan', 'x')->refresh();
        $this->assertSame(['gagal', 'Permintaan ini tidak bisa dikerjakan AI.'], [$g->status, $g->error]);
        $this->claude($this->teks('Besok dikirim ya, Pak.'));
        $this->assertSame('Besok dikirim ya, Pak.', AgentService::suggestReply($m->conversation));
        $this->assertSame(1, $m->conversation->messages()->count(), 'Saran tidak terkirim sendiri.');
        $this->assertSame(1, AgentTask::where('source', 'email')->count());
    }
}
