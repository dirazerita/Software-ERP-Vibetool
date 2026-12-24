<?php

namespace App\Services;

use Carbon\Carbon;

/** Pembaca CSV yang toleran: pemisah koma/titik koma/tab, judul kolom bebas huruf besar-kecil. */
class CsvReader
{
    public static function read(string $path, int $limit = 20000): array
    {
        $handle = fopen($path, 'r');
        $first = '';
        while (trim($first) === '' && ! feof($handle)) {
            $first = (string) fgets($handle);
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $separator = collect([',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")])->sortDesc()->keys()->first();
        $header = array_map(fn ($h) => static::key($h), str_getcsv(trim($first), $separator, '"', ''));
        $rows = [];
        while (($data = fgetcsv($handle, null, $separator, '"', '')) !== false && count($rows) < $limit) {
            if ($data === [null] || implode('', $data) === '') {
                continue;
            }
            $data = array_pad(array_slice($data, 0, count($header)), count($header), null);
            $rows[] = array_combine($header, $data);
        }
        fclose($handle);

        return $rows;
    }

    public static function key(?string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $text))), '_');
    }

    /** "1.250.000,50", "1,250,000.50", "Rp1.250.000", "(500)" semuanya terbaca. */
    public static function number(mixed $text): ?float
    {
        $text = trim((string) $text);
        if ($text === '' || ! preg_match('/\d/', $text)) {
            return null;
        }
        $negative = str_starts_with($text, '(') || str_contains($text, '-');
        $text = preg_replace('/[^0-9.,]/', '', $text);
        $dot = strrpos($text, '.');
        $comma = strrpos($text, ',');
        if ($dot !== false && $comma !== false) {
            $text = $comma > $dot ? str_replace(',', '.', str_replace('.', '', $text)) : str_replace(',', '', $text);
        } elseif ($comma !== false) {
            $text = preg_match('/,\d{3}(,|$)/', $text) ? str_replace(',', '', $text) : str_replace(',', '.', $text);
        } elseif ($dot !== false && preg_match('/^\d{1,3}(\.\d{3})+$/', $text)) {
            $text = str_replace('.', '', $text);
        }

        return ($negative ? -1 : 1) * (float) $text;
    }

    public static function date(mixed $text): ?string
    {
        $text = trim((string) $text);
        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d/m/y', '!Y/m/d', '!d M Y', '!Y-m-d H:i:s', '!Y-m-d H:i', '!d/m/Y H:i', '!d-m-Y H:i'] as $format) {
            $date = \DateTime::createFromFormat($format, $text);
            if ($date && $date->format(ltrim($format, '!')) === $text) {
                return $date->format('Y-m-d');
            }
        }
        try {
            return $text === '' ? null : Carbon::parse($text)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
