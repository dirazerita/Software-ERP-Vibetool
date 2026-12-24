<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\Tax;
use App\Models\User;
use App\Services\DocumentService;
use App\Support\Perm;
use App\Support\Tenant;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\DemoTestCase;

/** Layanan untuk aplikasi Android dan kasir luring. */
class PonselTest extends DemoTestCase
{
    protected Company $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::where('slug', 'kopi-nusantara-jaya')->firstOrFail();
        Tenant::set($this->c);
        PosSession::where('status', 'buka')->update(['status' => 'tutup', 'closed_at' => now()]);
        Tenant::set(null);
    }

    protected function masuk(string $who, array $more = []): TestResponse
    {
        return $this->postJson('/api/v1/ponsel/masuk', $more + ['email' => $who.'@demo.test', 'sandi' => 'demo12345', 'perangkat' => 'Uji']);
    }

    protected function api(string $token, string $method, string $path, array $data = []): TestResponse
    {
        auth()->forgetGuards();
        Perm::flush();

        return $this->withToken($token)->json($method, '/api/v1/ponsel/'.$path, $data);
    }

    public function test_masuk_dengan_kode_dan_pindah_perusahaan(): void
    {
        $this->masuk('pemilik', ['sandi' => 'salah'])->assertStatus(401);
        $t = $this->masuk('pemilik')->assertOk()->json('data');
        $this->api($t['token'], 'GET', 'beranda')->assertOk()->assertJsonPath('data.menu.kasir', true)->assertJsonCount(4, 'data.angka');
        if (count($t['pilihan']) > 1) {
            $lain = collect($t['pilihan'])->firstWhere('id', '!=', $t['perusahaan']['id']);
            $baru = $this->api($t['token'], 'POST', 'pindah', ['perusahaan' => $lain['id']])->assertOk()->json('data');
            $this->assertSame($lain['id'], $baru['perusahaan']['id']);
            $this->api($t['token'], 'GET', 'beranda')->assertStatus(401);
            $t = $baru;
        }
        $this->api($t['token'], 'POST', 'keluar')->assertOk();
        $this->api($t['token'], 'GET', 'beranda')->assertStatus(401);

        $rahasia = app(Google2FA::class)->generateSecretKey();
        User::where('email', 'sales@demo.test')->first()->saveAppAuthenticationSecret($rahasia);
        $this->masuk('sales')->assertStatus(409)->assertJsonPath('butuh_kode', true);
        $this->masuk('sales', ['kode' => '000000'])->assertStatus(401);
        $kode = app(Google2FA::class)->getCurrentOtp($rahasia);
        $this->masuk('sales', ['kode' => $kode])->assertOk();
        $this->masuk('sales', ['kode' => $kode])->assertStatus(401);
        foreach (range(1, 6) as $_) {
            $last = $this->masuk('sales');
        }
        $last->assertStatus(429);
    }

    public function test_kasir_luring_tidak_menggandakan_penjualan(): void
    {
        $token = $this->masuk('kasir')->assertOk()->json('data.token');
        Tenant::set($this->c);
        $p = Product::where('type', 'stok')->where('qty_on_hand', '>', 10)->where('is_sold', true)->where('tracking', 'tidak')->whereDoesntHave('children')->firstOrFail();
        $p->update(['tax_id' => Tax::where('code', 'PPN')->value('id')]);
        $mesin = PosRegister::where('is_active', true)->value('id');
        $harga = (float) $p->sale_price;
        $stok = (float) $p->refresh()->qty_on_hand;

        $k = $this->api($token, 'GET', 'kasir')->assertOk()->json('data');
        $this->assertNull($k['shift']);
        $kat = collect($this->api($token, 'GET', 'kasir/katalog')->assertOk()->json('data'))->firstWhere('id', $p->id);
        $this->assertEqualsWithDelta(0.11, $kat['pajak'], 0.0001);

        $jual = ['ref' => (string) Str::uuid(), 'luring' => true, 'waktu' => now()->subHours(3)->toIso8601String(), 'baris' => [['id' => $p->id, 'qty' => 2, 'satuan' => $p->unit_id, 'harga' => $harga]], 'bayar' => [['cara' => 'tunai', 'jumlah' => 10_000_000]]];
        $this->api($token, 'POST', 'kasir/jual', $jual)->assertStatus(422);
        $this->api($token, 'POST', 'kasir/buka', ['mesin' => $mesin, 'kas' => 100000])->assertOk()->assertJsonPath('data.transaksi', 0);

        // Harga naik di server setelah perangkat berjualan: yang tercatat tetap harga yang dibayar pembeli.
        Tenant::set($this->c);
        $p->update(['sale_price' => $harga + 5000]);
        $sum = DocumentService::totals([['qty' => 2, 'price' => $harga, 'tax' => $p->tax]], ['tax_inclusive' => (bool) Tenant::setting('pos.tax_inclusive', false)]);
        $a = $this->api($token, 'POST', 'kasir/jual', $jual)->assertOk()->json('data');
        $b = $this->api($token, 'POST', 'kasir/jual', $jual)->assertOk()->json('data');
        $this->assertSame($a['nomor'], $b['nomor']);
        $this->assertEqualsWithDelta($sum['total'], $a['total'], 0.01);
        Tenant::set($this->c);
        $doc = Document::where('client_ref', $jual['ref'])->sole();
        $this->assertSame('selesai', $doc->status);
        $this->assertEquals(-10000, $doc->meta['luring']['beda_harga']);
        $this->assertEquals($stok - 2, $p->refresh()->qty_on_hand);
        $this->assertSame(1, Payment::whereHas('allocations', fn ($q) => $q->where('document_id', $doc->id))->count());

        // Tersambung: harga dan promo dihitung server.
        $h = $this->api($token, 'POST', 'kasir/hitung', ['baris' => [['id' => $p->id, 'qty' => 1, 'harga' => 1]]])->assertOk()->json('data');
        $this->assertGreaterThan($harga, $h['total'] + $h['potongan']);
        $this->api($token, 'POST', 'kasir/jual', ['ref' => (string) Str::uuid(), 'baris' => [['id' => $p->id, 'qty' => 1, 'harga' => 1]], 'bayar' => [['cara' => 'tunai', 'jumlah' => 1]]])->assertStatus(422);
        $this->api($token, 'POST', 'kasir/jual', ['ref' => (string) Str::uuid(), 'waktu' => now()->subYear()->toIso8601String()] + $jual)->assertStatus(422);

        $s = $this->api($token, 'GET', 'kasir')->json('data.shift');
        $this->assertSame(1, $s['transaksi']);
        $this->assertEqualsWithDelta(100000 + $a['total'], $s['laci'], 0.01);
        $this->api($token, 'POST', 'kasir/tutup', ['kas' => $s['laci']])->assertOk()->assertJsonPath('data.selisih', 0);
    }

    public function test_absen_persetujuan_stok_dan_hak_akses(): void
    {
        Tenant::set($this->c);
        $u = User::where('email', 'sales@demo.test')->first();
        $e = Employee::where('user_id', $u->id)->first() ?? tap(Employee::where('status', 'aktif')->first())->update(['user_id' => $u->id]);
        Attendance::where('employee_id', $e->id)->where('date', now()->format('Y-m-d'))->delete();
        $token = $this->masuk('sales')->json('data.token');
        $this->api($token, 'POST', 'absen', ['lat' => -7.25, 'lng' => 112.75, 'palsu' => true])->assertStatus(422);
        Tenant::set($this->c);
        $office = Tenant::setting('hr.office') ?? [];
        $r = $this->api($token, 'POST', 'absen', ['lat' => $office['lat'] ?? -7.25, 'lng' => $office['lng'] ?? 112.75, 'akurasi' => 12, 'foto' => Tenant::setting('hr.selfie') ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents(base_path('docs/gambar/00-masuk.jpg'))) : null]);
        $r->assertOk();
        $this->assertNotNull($r->json('data.masuk'));
        $this->api($token, 'GET', 'absen')->assertOk()->assertJsonPath('data.hari_ini.masuk', $r->json('data.masuk'));
        $this->api($token, 'GET', 'kasir')->assertForbidden();
        $this->api($token, 'POST', 'persetujuan/999999', ['setuju' => true])->assertNotFound();

        $boss = $this->masuk('pemilik')->json('data.token');
        $list = $this->api($boss, 'GET', 'persetujuan')->assertOk()->json('data');
        if ($list) {
            $this->api($boss, 'POST', 'persetujuan/'.$list[0]['id'], ['setuju' => false, 'catatan' => 'Belum perlu'])->assertOk();
            $this->assertCount(count($list) - 1, $this->api($boss, 'GET', 'persetujuan')->json('data'));
        }
        $this->api($boss, 'GET', 'stok?cari=kopi')->assertOk()->assertJsonStructure(['data' => [['id', 'nama', 'stok', 'gudang']]]);
        $this->assertGreaterThan(0, ApiToken::withoutGlobalScopes()->where('name', 'like', 'Aplikasi:%')->count());
    }
}
