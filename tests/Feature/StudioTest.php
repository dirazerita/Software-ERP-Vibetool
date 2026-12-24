<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Filament\Pages\Studio\Aplikasi;
use App\Filament\Pages\Studio\Rancang;
use App\Models\ApiToken;
use App\Models\Role;
use App\Models\StudioModule;
use App\Models\StudioRecord;
use App\Models\User;
use App\Services\StudioService;
use App\Support\Tenant;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\ErpTestCase;

/** Studio: aplikasi buatan sendiri tanpa kode. */
class StudioTest extends ErpTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Filament::setTenant($this->company);
        Storage::fake('local');
    }

    protected function orang(string $peran): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->companies()->attach($this->company->id, ['role_id' => Role::where('name', $peran)->value('id')]);

        return $u;
    }

    protected function gagal(string $pesan, callable $do): void
    {
        try {
            $do();
            $this->fail('Seharusnya ditolak: '.$pesan);
        } catch (BizException $e) {
            $this->assertStringContainsString($pesan, $e->getMessage());
        }
    }

    public function test_merancang_lalu_memakai_aplikasi_dari_layar(): void
    {
        $page = Livewire::test(Rancang::class)->assertSee('Peminjaman barang')->call('mulai', 'biaya')->assertSee('Pratinjau formulir')->assertHasNoErrors();
        $page->set('data.name', 'Dana darurat')->call('simpan')->assertHasNoErrors()->assertNotified('Rancangan disimpan.');
        $m = StudioModule::sole();
        $this->assertSame('dana-darurat', $m->slug);
        $this->assertSame(['keperluan', 'dibutuhkan_tanggal', 'rincian', 'total'], array_column($m->fields, 'key'));

        $app = fn () => Livewire::withQueryParams(['m' => $m->slug])->test(Aplikasi::class);
        $app()->callAction('tambah', ['keperluan' => 'Ban', 'dibutuhkan_tanggal' => '2027-01-05', 'rincian' => [['uraian' => 'Ban luar', 'jumlah' => 4, 'harga' => 250000], ['uraian' => 'Pasang', 'jumlah' => 1, 'harga' => 50000]]])->assertHasNoActionErrors()->assertSee('DNA-0001');
        $r = StudioRecord::sole();
        $this->assertEqualsWithDelta(1050000, $r->data['total'], 0.01);
        $this->assertEqualsWithDelta(1000000, $r->data['rincian'][0]['subtotal'], 0.01);
        $this->assertSame(['Ban', 'Konsep'], [$r->title, $r->status]);
        $app()->callAction('tambah', ['keperluan' => ''])->assertHasActionErrors(['keperluan']);
        $app()->callTableAction('ubah', $r, ['keperluan' => 'Ban truk'])->assertHasNoTableActionErrors();
        $this->assertSame('Ban truk', $r->refresh()->title);
        $app()->callTableAction('tahap_'.md5('Disetujui'), $r)->assertHasNoTableActionErrors();
        $this->assertSame('Disetujui', $r->refresh()->status);
        $app()->mountTableAction('rincian', $r)->assertMountedActionModalSee('Ban luar');
        foreach (['papan', 'ringkasan', 'daftar'] as $t) {
            $app()->loadTable()->set('tampil', $t)->assertSee($t === 'ringkasan' ? 'Disetujui' : 'DNA-0001')->assertHasNoErrors();
        }
        $app()->searchTable('TRUK')->assertCanSeeTableRecords([$r])->searchTable('zzz')->assertCanNotSeeTableRecords([$r]);
        foreach (['keperluan', 'total', 'dibutuhkan_tanggal'] as $k) {
            $app()->sortTable('data.'.$k, 'desc')->assertCanSeeTableRecords([$r]);
        }
        $this->get(route('cetak.studio', $r))->assertOk()->assertHeader('content-type', 'application/pdf');
        $app()->call('unduh', 'csv')->assertFileDownloaded();

        $this->gagal('sudah ada isinya', fn () => StudioService::saveModule(['fields' => [['key' => 'keperluan', 'label' => 'Keperluan', 'jenis' => 'angka']]] + $m->toArray(), $m));
        $this->gagal('masih dipakai', fn () => StudioService::saveModule(['statuses' => [['nama' => 'Lain']]] + $m->toArray(), $m));
        $this->gagal('masih berisi data', fn () => StudioService::removeModule($m));
        $salin = StudioService::import(StudioService::export($m));
        $this->assertEquals([$m->fields, 'dana-darurat-2'], [$salin->fields, $salin->slug]);
    }

    public function test_rancangan_dan_isian_salah_ditolak(): void
    {
        $buat = fn (array $f) => StudioService::saveModule(['name' => 'X', 'fields' => $f]);
        $this->gagal('paling sedikit satu kolom', fn () => $buat([]));
        $this->gagal('Isi pilihan', fn () => $buat([['label' => 'A', 'jenis' => 'pilihan']]));
        $this->gagal('Kolom B', fn () => $buat([['label' => 'A', 'jenis' => 'angka'], ['label' => 'B', 'jenis' => 'rumus', 'rumus' => 'a * tidak_ada_kolomnya']]));
        $this->gagal('dua kolom', fn () => $buat([['label' => 'A', 'jenis' => 'teks'], ['label' => 'a', 'jenis' => 'teks']]));
        $this->gagal('hanya boleh huruf kecil', fn () => $buat([['label' => 'A', 'key' => "a') or 1=1 --", 'jenis' => 'teks']]));
        $m = $buat([['label' => 'Angka', 'jenis' => 'angka', 'wajib' => true], ['label' => 'Warna', 'jenis' => 'pilihan', 'pilihan' => ['Merah', 'Biru'], 'saring' => true], ['label' => 'Tanggal', 'jenis' => 'tanggal', 'bawaan' => 'hari ini', 'saring' => true], ['label' => 'Setuju', 'jenis' => 'ya_tidak', 'saring' => true], ['label' => 'Berkas', 'jenis' => 'berkas'], ['label' => 'Bagi', 'jenis' => 'rumus', 'rumus' => '100 / angka'], ['label' => 'Pelanggan', 'jenis' => 'data', 'tujuan' => 'mitra', 'saring' => true]]);
        $this->gagal('wajib diisi', fn () => StudioService::save($m, []));
        $this->gagal('harus berupa angka', fn () => StudioService::save($m, ['angka' => 'lima']));
        $this->gagal('tidak ada di pilihan', fn () => StudioService::save($m, ['angka' => 1, 'warna' => 'Hijau']));
        $this->gagal('bukan tanggal', fn () => StudioService::save($m, ['angka' => 1, 'tanggal' => 'besok lusa entah']));
        $this->gagal('tidak ditemukan', fn () => StudioService::save($m, ['angka' => 1, 'berkas' => 'sertifikat/rahasia.p12']));
        $this->gagal('tidak ditemukan', fn () => StudioService::save($m, ['angka' => 1, 'pelanggan' => 999999]));
        $c = $this->customer();
        $a = StudioService::save($m, ['angka' => 0, 'warna' => 'Merah', 'setuju' => true, 'pelanggan' => $c->id]);
        $b = StudioService::save($m, ['angka' => 9, 'warna' => 'Biru', 'tanggal' => '2020-01-01']);
        $this->assertEquals(0, $a->data['bagi'], 'Bagi nol tidak menggagalkan penyimpanan.');
        $this->assertSame(now()->format('Y-m-d'), $a->data['tanggal']);
        $app = Livewire::withQueryParams(['m' => $m->slug])->test(Aplikasi::class);
        $saring = fn (string $k, mixed $v) => $app->resetTableFilters()->filterTable('f_'.$k, $v)->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
        $saring('warna', 'Merah');
        $saring('setuju', 'ya');
        $saring('pelanggan', $c->id);
        $saring('tanggal', ['dari' => now()->subDay()->format('Y-m-d')]);
    }

    public function test_hak_akses_tahap_dan_kunci(): void
    {
        $gudang = Role::where('name', 'Gudang')->value('id');
        $sales = Role::where('name', 'Penjualan')->value('id');
        $m = StudioService::saveModule(['name' => 'Izin', 'fields' => [['label' => 'Judul', 'jenis' => 'teks']], 'statuses' => [['nama' => 'Baru'], ['nama' => 'Sah', 'peran' => [$sales], 'kunci' => true]], 'access' => ['lihat' => [$gudang], 'ubah' => [$sales]]]);
        $r = StudioService::save($m, ['judul' => 'Satu']);

        $this->actingAs($this->orang('Gudang'));
        $this->assertTrue(StudioService::can($m));
        $this->assertFalse(StudioService::can($m, 'ubah'));
        $this->gagal('tidak punya hak', fn () => StudioService::save($m, ['judul' => 'Dua']));
        $this->gagal('tidak boleh memindahkan', fn () => StudioService::move($m, $r, 'Sah'));
        Livewire::withQueryParams(['m' => $m->slug])->test(Aplikasi::class)->loadTable()->assertCanSeeTableRecords([$r])->assertActionHidden('tambah');
        $this->get(Rancang::getUrl())->assertForbidden();

        $this->actingAs($this->orang('Produksi'));
        $this->assertTrue(StudioService::mine()->isEmpty());
        $this->get(Aplikasi::getUrl(['m' => $m->slug]))->assertNotFound();

        $this->actingAs($this->orang('Penjualan'));
        StudioService::move($m, $r, 'Sah');
        $this->gagal('sudah dikunci', fn () => StudioService::save($m, ['judul' => 'Ubah'], $r->refresh()));
        $this->gagal('sudah dikunci', fn () => StudioService::remove($m, $r));
    }

    public function test_formulir_umum_dan_api(): void
    {
        $m = StudioService::saveModule(StudioService::templates()['keluhan']);
        $url = "/formulir/$m->token";
        auth()->logout();
        $this->get($url)->assertOk()->assertSee('Ceritanya')->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By', false);
        $isi = ['nama' => 'Rina', 'telepon' => '0812', 'jenis_keluhan' => 'Pelayanan', 'ceritanya' => 'Lama'];
        $this->post($url, ['isi' => ['nama' => 'Rina']])->assertSessionHas('galat');
        $this->post($url, ['isi' => $isi, 'situs_web' => 'spam'])->assertSessionHas('ok');
        $this->assertSame(0, StudioRecord::withoutGlobalScopes()->count());
        $this->post($url, ['isi' => $isi + ['status' => 'Selesai']])->assertSessionHas('ok');
        Tenant::set($this->company);
        $r = StudioRecord::sole();
        $this->assertSame(['Masuk', 'formulir', 'KLH-0001'], [$r->status, $r->source, $r->number]);
        $m->update(['public_form' => false]);
        $this->get($url)->assertNotFound();

        $plain = str_repeat('k', 48);
        ApiToken::create(['user_id' => $this->owner->id, 'name' => 'uji', 'token' => hash('sha256', $plain), 'abilities' => ['tulis']]);
        $h = ['Authorization' => 'Bearer '.$plain];
        $this->getJson('/api/v1/aplikasi', $h)->assertOk()->assertJsonPath('data.0.slug', $m->slug);
        $this->postJson("/api/v1/aplikasi/$m->slug", ['data' => ['nama' => 'X']], $h)->assertStatus(422);
        $id = $this->postJson("/api/v1/aplikasi/$m->slug", ['data' => $isi, 'tahap' => 'Ditangani'], $h)->assertCreated()->assertJsonPath('data.status', 'Ditangani')->json('data.id');
        $this->putJson("/api/v1/aplikasi/$m->slug/$id", ['data' => ['nama' => 'Baru']], $h)->assertOk()->assertJsonPath('data.data.nama', 'Baru')->assertJsonPath('data.data.telepon', '0812');
        $this->getJson("/api/v1/aplikasi/$m->slug?cari=baru", $h)->assertOk()->assertJsonPath('jumlah', 1);
    }
}
