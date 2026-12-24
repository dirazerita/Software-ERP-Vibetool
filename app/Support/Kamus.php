<?php

namespace App\Support;

/**
 * Pilihan bahasa layar. Semua layar ditulis dalam bahasa Indonesia; bila pengguna memilih bahasa lain,
 * teksnya diganti saat halaman dikirim memakai kamus di lang/kamus/{kode}.json. Layar baru cukup
 * menambah barisnya di kamus itu. "BahasaTest" menyebutkan teks yang belum ada terjemahannya.
 *
 * Kunci yang memuat {} adalah pola, misalnya "{} dibuat." => "{} created.". {#} hanya cocok dengan angka
 * atau tanggal, dan {=} hanya dengan teks yang juga ada di kamus. Terjemahannya selalu memakai {}.
 */
class Kamus
{
    public const BAHASA = ['id' => 'Bahasa Indonesia', 'en' => 'English', 'ms' => 'Bahasa Melayu', 'zh_CN' => '简体中文'];

    /** Atribut HTML yang dibaca pengguna. */
    protected const ATTRS = 'placeholder|title|aria-label|alt|wire:confirm|data-label';

    protected static array $loaded = [];

    /** @var ?callable(string): void dipakai tes untuk mencatat teks tanpa terjemahan */
    public static $missing = null;

    public static function active(): bool
    {
        return app()->getLocale() !== 'id' && static::known(app()->getLocale());
    }

    /** Bahasa bawaan, atau bahasa buatan perusahaan dengan kode "k{nomor perusahaan}_{kode}". */
    public static function known(mixed $code): bool
    {
        return is_string($code) && (isset(self::BAHASA[$code]) || (($file = static::file($code)) && is_file($file)));
    }

    /** Pilihan untuk pengguna atau pengunjung saat ini. @return array<string, string> */
    public static function pilihan(): array
    {
        $own = [];
        foreach (Tenant::get() ? [Tenant::get()] : [] as $c) {
            foreach ($c->settings['bahasa'] ?? [] as $code => $x) {
                $own["k{$c->id}_$code"] = $x['nama'];
            }
        }

        return self::BAHASA + $own;
    }

    public static function file(string $code): ?string
    {
        return preg_match('/^k(\d+)_([a-z]{2,8})$/', $code, $m) ? storage_path("app/private/kamus/$m[1]/$m[2].json") : null;
    }

    public static function flush(): void
    {
        static::$loaded = [];
    }

    /** @return array{0: array<string, string>, 1: array<int, array{0: string, 1: string, 2: array<int, string>, 3: int}>} */
    protected static function book(): array
    {
        $code = app()->getLocale();
        if (! isset(static::$loaded[$code])) {
            $exact = $patterns = [];
            $read = fn (string $file) => is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
            $own = static::file($code);
            $words = $read($own ?? lang_path("kamus/$code.json"));
            if ($own) {
                // Yang belum diterjemahkan tampil dalam bahasa dasarnya.
                $base = $words['_dasar'] ?? 'id';
                unset($words['_dasar']);
                $words = array_filter($words, fn ($v) => $v !== '') + ($base !== 'id' && isset(self::BAHASA[$base]) ? $read(lang_path("kamus/$base.json")) : []);
            }
            foreach ($words as $from => $to) {
                if (preg_match_all('/\{([#=]?)\}/', $from, $kinds)) {
                    $regex = strtr(preg_quote($from, '/'), ['\{\}' => '(.+?)', '\{\=\}' => '(.+?)', '\{\#\}' => '(-?(?:Rp ?)?\d[^\s]*(?: \d[^\s]*)*)']);
                    $patterns[] = ['/^'.$regex.'$/su', $to, $kinds[1], strlen($from)];
                } else {
                    $exact[$from] = $to;
                }
            }
            usort($patterns, fn ($a, $b) => $b[3] <=> $a[3]); // yang paling khusus lebih dulu
            static::$loaded[$code] = [$exact, $patterns];
        }

        return static::$loaded[$code];
    }

    /** Satu kalimat atau label. Yang tidak dikenal, misalnya nama orang, dikembalikan apa adanya. */
    public static function teks(?string $text): string
    {
        $text = (string) $text;
        if (! static::active() || ! preg_match('/\pL{2}/u', $text)) {
            return $text;
        }
        $key = trim(preg_replace('/\s+/u', ' ', $text));
        $new = static::find($key);
        if ($new === null) {
            static::$missing && (static::$missing)($key);

            return $text;
        }

        return preg_match('/^(\s*).*?(\s*)$/su', $text, $m) ? $m[1].$new.$m[2] : $new;
    }

    protected static function find(string $key, int $depth = 0): ?string
    {
        [$exact, $patterns] = static::book();
        if (isset($exact[$key])) {
            return $exact[$key];
        }
        // Label yang ditulis dengan huruf kecil di tengah kalimat.
        $upper = mb_strtoupper(mb_substr($key, 0, 1)).mb_substr($key, 1);
        if ($upper !== $key && isset($exact[$upper])) {
            return lcfirst($exact[$upper]);
        }
        // Tanda baca di ujung tidak perlu baris sendiri di kamus.
        if (preg_match('/^(.*\pL.*?)(\s*[:.*?]|\.\.\.)$/su', $key, $m) && isset($exact[$m[1]])) {
            return $exact[$m[1]].$m[2];
        }
        if ($depth > 2) {
            return null;
        }
        foreach ($patterns as [$regex, $to, $kinds]) {
            if (! preg_match($regex, $key, $m)) {
                continue;
            }
            foreach (array_slice($m, 1) as $i => $part) {
                $known = static::find(trim($part), $depth + 1);
                if ($known === null && $kinds[$i] === '=') {
                    continue 2;
                }
                $to = preg_replace('/\{\}/', addcslashes($known ?? $part, '\\$'), $to, 1);
            }

            return $to;
        }
        // "Label: isi", dan akun dengan nomornya, misalnya "1102 Bank BCA".
        if (preg_match('/^([^:]{2,60}): (.+)$/su', $key, $m) && ($label = static::find($m[1], 3)) !== null) {
            return $label.': '.(static::find($m[2], $depth + 1) ?? $m[2]);
        }
        if (preg_match('/^(\d[\d.]*) (\pL.+)$/su', $key, $m) && ($name = static::find($m[2], $depth + 1)) !== null) {
            return $m[1].' '.$name;
        }
        // Daftar yang dipisah koma atau titik tengah diterjemahkan satu per satu.
        foreach ([' · ', ', ', ' > '] as $mark) {
            if (str_contains($key, $mark)) {
                $parts = explode($mark, $key);
                $new = array_map(fn ($p) => static::find($p, $depth + 1), $parts);
                if (array_filter($new)) {
                    return implode($mark, array_map(fn ($n, $p) => $n ?? $p, $new, $parts));
                }
            }
        }

        return null;
    }

    public static function daftar(array $texts): array
    {
        return array_map(fn ($t) => is_string($t) ? static::teks($t) : $t, $texts);
    }

    /** Teks dan atribut yang terbaca saja; isian pengguna, skrip, dan gaya tidak disentuh. */
    public static function html(string $html): string
    {
        if (! static::active() || $html === '') {
            return $html;
        }
        $say = function (string $raw) {
            $plain = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $new = static::teks($plain);

            return $new === $plain ? $raw : htmlspecialchars($new, ENT_QUOTES, 'UTF-8');
        };
        $out = preg_replace_callback('#<(script|style|textarea|pre|code)\b.*?</\1>|<!--.*?-->|<[a-zA-Z/!](?:[^>"\']|"[^"]*"|\'[^\']*\')*>|[^<]+#su', function (array $m) use ($say) {
            $part = $m[0];
            if ($part[0] !== '<') {
                return trim($part) === '' ? $part : $say($part);
            }
            if (! empty($m[1])) {
                // Tag pembuka textarea tetap punya petunjuk isian.
                return strtolower($m[1]) === 'textarea' ? preg_replace_callback('/^<textarea[^>]*>/i', fn ($t) => static::attrs($t[0], $say), $part) : $part;
            }

            return static::attrs($part, $say);
        }, $html);

        return $out ?? $html;
    }

    protected static function attrs(string $tag, callable $say): string
    {
        if (preg_match('/\s(?:'.self::ATTRS.')=/', $tag)) {
            $tag = preg_replace_callback('/(\s(?:'.self::ATTRS.')=)"([^"]*)"/', fn ($a) => $a[1].'"'.$say($a[2]).'"', $tag);
        }
        // Di dalam JavaScript, tanda petik diamankan untuk JavaScript dulu, baru untuk HTML.
        $js = function (string $raw) {
            $plain = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $new = static::teks($plain);

            return $new === $plain ? $raw : htmlspecialchars(addcslashes($new, "'\\"), ENT_QUOTES, 'UTF-8');
        };
        // Keterangan yang muncul saat ditunjuk ditulis Filament sebagai isi JavaScript.
        if (str_contains($tag, 'content: ')) {
            $tag = preg_replace_callback("/(content: )'([^'\\\\]*)'/", fn ($a) => $a[1]."'".$js($a[2])."'", $tag);
        }

        // Teks di dalam x-text layar kasir dan absen.
        if (preg_match('/\s(?:x-text|:aria-label)="/', $tag)) {
            $tag = preg_replace_callback('/(\s(?:x-text|:aria-label)=)"([^"]*)"/', fn ($a) => $a[1].'"'.preg_replace_callback("/'([^'\\\\]*\pL{3}[^'\\\\]*)'/u", fn ($t) => "'".$js($t[1])."'", $a[2]).'"', $tag);
        }

        return $tag;
    }
}
