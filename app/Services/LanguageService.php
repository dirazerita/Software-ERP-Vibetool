<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\User;
use App\Support\Kamus;
use App\Support\Perm;
use App\Support\Tenant;

/** Bahasa tambahan buatan perusahaan: unduh daftar teks, terjemahkan, lalu unggah. */
class LanguageService
{
    /** @return array<string, array{nama: string, dasar: string, terisi: int}> */
    public static function all(): array
    {
        return Tenant::require()->settings['bahasa'] ?? [];
    }

    protected static function words(string $code): array
    {
        $file = Kamus::file('k'.Tenant::id().'_'.$code);

        return $file && is_file($file) ? json_decode((string) file_get_contents($file), true) ?: [] : [];
    }

    /** Baris: teks asli, bahasa Inggris, terjemahan. */
    public static function sheet(?string $code): iterable
    {
        $now = $code ? static::words($code) : [];
        foreach (json_decode((string) file_get_contents(lang_path('kamus/en.json')), true) as $id => $en) {
            yield [$id, $en, $now[$id] ?? ''];
        }
    }

    /** @return array{terisi: int, dilewati: int} */
    public static function import(string $code, string $name, string $base, string $path): array
    {
        Perm::authorize('pengaturan', 'ubah');
        preg_match('/^[a-z]{2,8}$/', $code) || throw new BizException('Kode bahasa hanya boleh 2 sampai 8 huruf kecil, misalnya jv atau su.');
        isset(Kamus::BAHASA[$base]) || throw new BizException('Bahasa dasarnya tidak dikenal.');
        $name = trim(strip_tags($name));
        $name === '' && throw new BizException('Beri nama bahasanya.');
        $known = json_decode((string) file_get_contents(lang_path('kamus/en.json')), true);
        $words = static::words($code);
        $skip = 0;
        $rows = CsvReader::read($path, 30000);
        if (! $rows || ! array_key_exists('terjemahan', $rows[0]) || ! array_key_exists('bahasa_indonesia', $rows[0])) {
            throw new BizException('Pakai berkas CSV yang diunduh dari halaman ini. Judul kolomnya jangan diubah.');
        }
        foreach ($rows as $r) {
            // Tanda petik di depan ditambahkan saat ekspor supaya Excel tidak menganggapnya rumus.
            $strip = fn ($v) => trim(preg_replace("/^'(?=[=+\\-@])/", '', (string) $v));
            [$from, $to] = [$strip($r['bahasa_indonesia']), $strip($r['terjemahan'])];
            if ($to === '') {
                continue;
            }
            // Tempat isian {} harus sama banyak supaya angka dan nama tidak hilang.
            if (! isset($known[$from]) || preg_match_all('/\{[#=]?\}/', $from) !== substr_count($to, '{}') || mb_strlen($to) > 2000) {
                $skip++;

                continue;
            }
            $words[$from] = $to;
        }
        unset($words['_dasar']);
        $words || throw new BizException('Belum ada baris yang diterjemahkan.');
        $file = Kamus::file('k'.Tenant::id().'_'.$code);
        is_dir(dirname($file)) || mkdir(dirname($file), 0755, true);
        file_put_contents($file, json_encode(['_dasar' => $base] + $words, JSON_UNESCAPED_UNICODE), LOCK_EX);
        static::note($code, ['nama' => mb_substr($name, 0, 40), 'dasar' => $base, 'terisi' => count($words)]);

        return ['terisi' => count($words), 'dilewati' => $skip];
    }

    public static function remove(string $code): void
    {
        Perm::authorize('pengaturan', 'ubah');
        $full = 'k'.Tenant::id().'_'.$code;
        ($file = Kamus::file($full)) && is_file($file) && unlink($file);
        User::where('locale', $full)->update(['locale' => 'id']);
        static::note($code, null);
    }

    protected static function note(string $code, ?array $info): void
    {
        $company = Tenant::require();
        $settings = $company->settings ?? [];
        $all = $settings['bahasa'] ?? [];
        unset($all[$code]);
        $info && $all[$code] = $info;
        $settings['bahasa'] = $all;
        $company->update(['settings' => $settings]);
        Tenant::set($company->refresh());
        Kamus::flush();
    }
}
