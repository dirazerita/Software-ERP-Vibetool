<?php

namespace App\Services;

/** Rekening koran SWIFT MT940, format yang disediakan internet banking bisnis. */
class Mt940
{
    public static function is(string $path): bool
    {
        $head = (string) file_get_contents($path, false, null, 0, 4000);

        return preg_match('/^:20:/m', $head) === 1 && preg_match('/^:60[FM]:/m', $head) === 1;
    }

    /** @return array<int, array{tanggal: string, jumlah: string, keterangan: string, referensi: ?string}> */
    public static function read(string $path): array
    {
        $rows = [];
        $text = str_replace(["\r\n", "\r"], "\n", (string) file_get_contents($path));
        // Satu kolom bisa bersambung ke beberapa baris sampai tanda ":nn:" berikutnya.
        preg_match_all('/^:(\d\d[A-Z]?):(.*?)(?=^:\d\d[A-Z]?:|^-\}?|\z)/ms', $text, $fields, PREG_SET_ORDER);
        foreach ($fields as [, $tag, $value]) {
            if ($tag === '61' && preg_match('/^(\d\d)(\d\d)(\d\d)(?:\d{4})?(R?[CD])[A-Z]?(\d+,\d*)([A-Z][A-Z0-9]{3})?([^\n]*)/', $value, $m)) {
                $minus = in_array($m[4], ['D', 'RC'], true);
                $rows[] = ['tanggal' => "20{$m[1]}-{$m[2]}-{$m[3]}", 'jumlah' => ($minus ? '-' : '').rtrim(str_replace(',', '.', $m[5]), '.'), 'keterangan' => '', 'referensi' => trim(explode('//', $m[7])[0]) ?: null];
            } elseif ($tag === '86' && $rows) {
                $last = array_key_last($rows);
                $rows[$last]['keterangan'] = $rows[$last]['keterangan'] === '' ? trim(preg_replace('/\s+/', ' ', str_replace("\n", ' ', $value))) : $rows[$last]['keterangan'];
            }
        }

        return $rows;
    }
}
