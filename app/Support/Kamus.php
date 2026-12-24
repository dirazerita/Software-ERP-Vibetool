<?php

namespace App\Support;

/**
 * Pilihan bahasa layar. Semua layar ditulis dalam bahasa Indonesia; bila pengguna memilih bahasa lain,
 * teksnya diganti saat halaman dikirim memakai kamus di lang/kamus/{kode}.json. Layar baru cukup
 * menambah barisnya di kamus itu. "BahasaTest" menyebutkan teks yang belum ada terjemahannya.
 *
 * Kunci yang memuat {} adalah pola, misalnya "{} baris baru" => "{} new rows".
 */
class Kamus
{
    public const BAHASA = ['id' => 'Bahasa Indonesia', 'en' => 'English'];

    /** Atribut HTML yang dibaca pengguna. */
    protected const ATTRS = 'placeholder|title|aria-label|alt|wire:confirm|data-label';

    protected static array $loaded = [];

    /** @var ?callable(string): void dipakai tes untuk mencatat teks tanpa terjemahan */
    public static $missing = null;

    public static function active(): bool
    {
        return app()->getLocale() !== 'id' && isset(self::BAHASA[app()->getLocale()]);
    }

    /** @return array{0: array<string, string>, 1: array<int, array{0: string, 1: string}>} */
    protected static function book(): array
    {
        $code = app()->getLocale();
        if (! isset(static::$loaded[$code])) {
            $exact = $patterns = [];
            $file = lang_path("kamus/$code.json");
            foreach (is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [] as $from => $to) {
                if (str_contains($from, '{}')) {
                    $patterns[] = ['/^'.str_replace('\{\}', '(.+?)', preg_quote($from, '/')).'$/su', $to];
                } else {
                    $exact[$from] = $to;
                }
            }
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
        // Tanda baca di ujung tidak perlu baris sendiri di kamus.
        if (preg_match('/^(.*\pL.*?)(\s*[:.*?]|\.\.\.)$/su', $key, $m) && isset($exact[$m[1]])) {
            return $exact[$m[1]].$m[2];
        }
        if ($depth > 2) {
            return null;
        }
        foreach ($patterns as [$regex, $to]) {
            if (preg_match($regex, $key, $m)) {
                foreach (array_slice($m, 1) as $part) {
                    $to = preg_replace('/\{\}/', addcslashes(static::find(trim($part), $depth + 1) ?? $part, '\\$'), $to, 1);
                }

                return $to;
            }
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
        // Keterangan yang muncul saat ditunjuk ditulis Filament sebagai isi JavaScript.
        if (str_contains($tag, 'content: ')) {
            $tag = preg_replace_callback("/(content: )'([^'\\\\]*)'/", fn ($a) => $a[1]."'".addcslashes($say($a[2]), "'\\")."'", $tag);
        }

        return $tag;
    }
}
