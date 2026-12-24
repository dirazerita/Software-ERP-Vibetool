<?php

namespace App\Support;

class Rp
{
    public static function f(float|int|string|null $value, string $currency = 'IDR'): string
    {
        $value = (float) $value;
        $symbol = $currency === 'IDR' ? 'Rp' : $currency.' ';
        $decimals = $currency === 'IDR' && abs($value - round($value)) < 0.005 ? 0 : 2;

        return ($value < 0 ? '-' : '').$symbol.number_format(abs($value), $decimals, ',', '.');
    }

    /** Angka tanpa simbol, nol di belakang koma dibuang. */
    public static function n(float|int|string|null $value, int $max = 2): string
    {
        $text = number_format((float) $value, $max, ',', '.');

        return str_contains($text, ',') ? rtrim(rtrim($text, '0'), ',') : $text;
    }

    public static function short(float|int|null $value): string
    {
        $abs = abs((float) $value);
        $sign = $value < 0 ? '-' : '';

        return $sign.match (true) {
            $abs >= 1e12 => 'Rp'.self::n($abs / 1e12, 2).' T',
            $abs >= 1e9 => 'Rp'.self::n($abs / 1e9, 2).' M',
            $abs >= 1e6 => 'Rp'.self::n($abs / 1e6, 1).' jt',
            $abs >= 1e3 => 'Rp'.self::n($abs / 1e3, 0).' rb',
            default => 'Rp'.self::n($abs, 0),
        };
    }

    public static function terbilang(float|int $value): string
    {
        $value = (int) round(abs($value));
        $words = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        $say = function (int $n) use (&$say, $words): string {
            return trim(match (true) {
                $n < 12 => $words[$n],
                $n < 20 => $say($n - 10).' belas',
                $n < 100 => $say(intdiv($n, 10)).' puluh '.$say($n % 10),
                $n < 200 => 'seratus '.$say($n - 100),
                $n < 1000 => $say(intdiv($n, 100)).' ratus '.$say($n % 100),
                $n < 2000 => 'seribu '.$say($n - 1000),
                $n < 1_000_000 => $say(intdiv($n, 1000)).' ribu '.$say($n % 1000),
                $n < 1_000_000_000 => $say(intdiv($n, 1_000_000)).' juta '.$say($n % 1_000_000),
                $n < 1_000_000_000_000 => $say(intdiv($n, 1_000_000_000)).' miliar '.$say($n % 1_000_000_000),
                default => $say(intdiv($n, 1_000_000_000_000)).' triliun '.$say($n % 1_000_000_000_000),
            });
        };

        return $value === 0 ? 'nol' : preg_replace('/\s+/', ' ', $say($value));
    }
}
