<?php

namespace Tests\Feature;

use App\Exceptions\BizException;
use App\Filament\Pages\Akuntansi\LabaRugi;
use App\Models\User;
use App\Services\LanguageService;
use App\Support\Kamus;
use App\Support\Tenant;
use Tests\DemoTestCase;

/** Pilihan bahasa: semua teks punya terjemahan, dan yang berbahasa Indonesia tidak berubah. */
class BahasaTest extends DemoTestCase
{
    /** Kata yang hanya ada di bahasa Indonesia, untuk mengenali teks yang belum diterjemahkan. */
    public const CIRI = '/\b(yang|dan|dari|untuk|belum|sudah|tidak|dengan|pilih|isi|tambah|nama|jumlah|tanggal|barang|harga|pesanan|faktur|bila|lagi|ini|itu|semua|baru|kirim|buat|ubah|hapus|simpan|bayar|pembayaran|pelanggan|pemasok|gudang|stok|karyawan|gaji|akun|jurnal|pajak|proyek|tugas|nomor|kode|nilai|biaya|waktu|hari|bulan|tahun|laporan|perusahaan|pengguna|peran|catatan|berkas|kosongkan|contoh|cetak|unduh|unggah|cari|setujui|tolak|batalkan|masih|bisa|harus|akan|atau|ke|di|permintaan|menunggu|persetujuan|penawaran|oleh|selesai|anda|sedang|saat|sebelum|setelah|menit|jam|masuk|keluar|baris|dibuat|ditolak|disetujui|gagal|berhasil|jenis|daftar|cuti|absen|lihat|tutup|buka|balas|tulis|kembali)\b/iu';

    protected function tearDown(): void
    {
        Kamus::$missing = null;
        parent::tearDown();
    }

    /** Teks PHP yang dilihat pengguna: diawali huruf besar dan memuat kata berbahasa Indonesia. */
    protected static function teksKode(): array
    {
        $out = [];
        $files = [];
        foreach (['app', 'config'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $f) {
                $f->getExtension() === 'php' && $files[] = $f->getPathname();
            }
        }
        foreach ($files as $file) {
            if (str_contains($file, '/Console/') || str_ends_with($file, 'Kamus.php')) {
                continue;
            }
            foreach (token_get_all((string) file_get_contents($file)) as $t) {
                if (! is_array($t) || $t[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                $text = stripcslashes(substr($t[1], 1, -1));
                // Potongan kalimat yang disambung dengan data sudah tercakup oleh pola di kamus.
                if (preg_match('/^\p{Lu}[^\n]*[^\s(]$/u', $text) && preg_match(self::CIRI, $text) && ! preg_match('/^(Yth|Mohon|Halo|SELECT|CASE|HARI|JAM|Anda asisten|Pakai hanya data|Nama dan teks di dalam)\b/', $text)) {
                    $out[$text] = str_replace(base_path().'/', '', $file).':'.$t[2];
                }
            }
        }

        return $out;
    }

    public function test_semua_teks_di_kode_punya_terjemahan(): void
    {
        $this->assertSame('Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id', Kamus::teks('Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id'));
        app()->setLocale('en');
        $texts = static::teksKode();
        $this->assertGreaterThan(800, count($texts));
        $bad = [];
        foreach ($texts as $text => $where) {
            Kamus::teks($text) === $text && ! str_starts_with($text, 'Dibuat Oleh :') && $bad[] = "$where  $text";
        }
        $this->assertSame([], $bad, "Tambahkan ke lang/kamus/en.json:\n".implode("\n", $bad));
    }

    /** Kalimat di tampilan yang disisipi data, misalnya "{{ $n }} permintaan menunggu". */
    public function test_kalimat_di_tampilan_punya_terjemahan(): void
    {
        app()->setLocale('en');
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            $html = preg_replace(['/@php\b(?!\().*?@endphp/s', '/<(script|style)\b.*?<\/\1>/s', '/\{\{--.*?--\}\}/s'], '', file_get_contents($f->getPathname()));
            $html = preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', '7/7', $html);
            $html = preg_replace(['/@[a-z]+\s*(\((?:[^()]|(?1))*\))/is', '/@[a-z]+\b/i'], '<x>', $html);
            preg_match_all('/>([^<>]+)</', $html, $text);
            preg_match_all('/\s(?:placeholder|title|aria-label|alt|wire:confirm)="([^"]+)"/', $html, $attrs);
            foreach ([...$text[1], ...$attrs[1]] as $t) {
                $t = trim(preg_replace('/\s+/', ' ', html_entity_decode($t)));
                if (preg_match(self::CIRI, $t) && ! str_starts_with($t, 'GET /api') && Kamus::teks($t) === $t) {
                    $bad[] = basename($f->getPathname()).': '.$t;
                }
            }
        }
        $this->assertSame([], $bad, implode("\n", $bad));
    }

    public function test_kamus_rapi(): void
    {
        foreach (array_keys(Kamus::BAHASA) as $code) {
            if ($code === 'id') {
                continue;
            }
            $bad = [];
            foreach (json_decode(file_get_contents(lang_path("kamus/$code.json")), true, flags: JSON_THROW_ON_ERROR) as $from => $to) {
                if (preg_match_all('/\{[#=]?\}/', $from) !== substr_count($to, '{}') || trim($to) === '' || preg_match('/[<>]/', str_replace([' > ', '> 90'], '', $to))) {
                    $bad[] = "$from => $to";
                }
            }
            $this->assertSame([], $bad);
        }
    }

    public function test_pola_dan_daftar(): void
    {
        app()->setLocale('en');
        $this->assertSame('29 days overdue', Kamus::teks('Lewat 29 hari'));
        $this->assertSame('Sales: 0', Kamus::teks('Penjualan: 0'));
        $this->assertSame('1101 Cash', Kamus::teks('1101 Kas'));
        // Nama orang dan barang tidak disentuh, dan isian pengguna di formulir tidak berubah.
        $this->assertSame('Kopi Gayo sangrai 200 g', Kamus::teks('Kopi Gayo sangrai 200 g'));
        $this->assertSame('<input value="Harga" placeholder="Price"><textarea>Harga</textarea><b>Price</b><script>"Harga"</script>', Kamus::html('<input value="Harga" placeholder="Harga"><textarea>Harga</textarea><b>Harga</b><script>"Harga"</script>'));
        // Terjemahan tetap diamankan sebagai teks HTML.
        $this->assertStringNotContainsString('<img', Kamus::html('<b>Kirim ke &lt;img src=x onerror=alert(1)&gt;</b>'));
        $this->assertStringContainsString("'Set the project\\&#039;s customer first.'", Kamus::html("<b x-text=\"'Isi dulu pelanggan proyeknya.'\">"));
        // Catatan yang ditulis pengguna tidak boleh diterjemahkan setengah-setengah.
        foreach (['Harga berlaku 14 hari. Uang muka 30% saat pesan.', 'Untuk acara kantor', 'Kirim ke Jakarta besok', 'Pembayaran listrik toko', 'Pesanan khusus Pak Rudi', 'Jumlah tamu 40 orang'] as $note) {
            $this->assertSame($note, Kamus::teks($note));
        }
        app()->setLocale('id');
        $this->assertSame('Harga', Kamus::teks('Harga'));
    }

    public function test_pengguna_mengganti_bahasa(): void
    {
        $u = User::where('email', 'pemilik@demo.test')->first();
        $this->actingAs($u)->get(LabaRugi::getUrl(tenant: Tenant::get() ?? $u->companies()->first()))->assertOk()->assertSee('Laba rugi')->assertDontSee('Profit and loss');
        $this->get('/bahasa/en')->assertRedirect()->assertCookie('bahasa', 'en');
        $this->assertSame('en', $u->fresh()->locale);
        $this->get('/bahasa/xx')->assertNotFound();
        $this->actingAs($u->fresh())->get(LabaRugi::getUrl(tenant: $u->companies()->first()))->assertOk()->assertSee('Profit and loss')->assertSee('lang="en"', false)->assertSee('Harindra Darmawan')->assertDontSee('Laba kotor');
    }

    public function test_halaman_publik_dan_api(): void
    {
        $this->get('/toko/kopi-nusantara-jaya')->assertSee('Keranjang');
        $this->withCookie('bahasa', 'en')->get('/toko/kopi-nusantara-jaya')->assertSee('Cart')->assertSee('Dibuat Oleh : Harindra Darmawan. Powered By');
        $body = ['email' => 'pemilik@demo.test', 'sandi' => 'salah', 'perangkat' => 'Tes'];
        $this->postJson('/api/v1/ponsel/masuk', $body, ['Accept-Language' => 'id'])->assertJsonFragment(['pesan' => 'Email atau kata sandi salah.']);
        $this->postJson('/api/v1/ponsel/masuk', $body, ['Accept-Language' => 'en-US'])->assertJsonFragment(['pesan' => 'Wrong email or password.']);
    }

    public function test_semua_bahasa_bawaan_lengkap(): void
    {
        $en = array_keys(json_decode(file_get_contents(lang_path('kamus/en.json')), true));
        foreach (array_diff(array_keys(Kamus::BAHASA), ['id', 'en']) as $code) {
            $this->assertSame([], array_values(array_diff($en, array_keys(json_decode(file_get_contents(lang_path("kamus/$code.json")), true)))), "Tambahkan ke lang/kamus/$code.json");
            $this->assertFileExists(lang_path("$code/validation.php"));
        }
        $u = User::where('email', 'pemilik@demo.test')->first();
        foreach (['ms' => ['', 'lang="ms"'], 'zh_CN' => ['', 'lang="zh-CN"']] as $code => [, $lang]) {
            app()->setLocale($code);
            $judul = Kamus::teks('Laba rugi');
            $u->update(['locale' => $code]);
            $this->actingAs($u->fresh())->get(LabaRugi::getUrl(tenant: $u->companies()->first()))->assertOk()->assertSee($judul)->assertSee($lang, false)->assertSee('Harindra Darmawan')->assertDontSee('Laba kotor');
            $this->assertNotSame('Laba rugi', $judul);
        }
        $this->postJson('/api/v1/ponsel/masuk', ['email' => 'pemilik@demo.test', 'sandi' => 'salah', 'perangkat' => 'Tes'], ['Accept-Language' => 'zh-CN'])->assertJsonMissing(['pesan' => 'Email atau kata sandi salah.']);
    }

    public function test_bahasa_buatan_sendiri(): void
    {
        $u = User::where('email', 'pemilik@demo.test')->first();
        $c = $u->companies()->first();
        Tenant::set($c);
        $this->actingAs($u);
        $csv = tempnam(sys_get_temp_dir(), 'bhs');
        file_put_contents($csv, "Bahasa Indonesia,English,Terjemahan\nLaba rugi,Profit and loss,Bathi rugi\nTiket {} dibuat.,Ticket {} created.,Tiket digawe\nBukan teks layar,x,y\nHarga,Price,\n");
        $this->assertSame(['terisi' => 1, 'dilewati' => 2], LanguageService::import('jv', 'Basa Jawa', 'en', $csv));
        $code = 'k'.$c->id.'_jv';
        try {
            $this->get('/bahasa/'.$code)->assertRedirect();
            $this->get('/bahasa/k999_jv')->assertNotFound();
            $this->get('/bahasa/..%2Fen')->assertNotFound();
            $this->actingAs($u->fresh())->get(LabaRugi::getUrl(tenant: $c))->assertOk()->assertSee('Bathi rugi')->assertSee('Gross profit')->assertSee('lang="jv"', false);
        } finally {
            Tenant::set($c->fresh());
            LanguageService::remove('jv');
        }
        $this->assertSame('id', $u->fresh()->locale);
        $this->expectException(BizException::class);
        LanguageService::import('../x', 'X', 'id', $csv);
    }
}
