<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMove;

/** Peramalan sederhana yang bisa dijelaskan: tren linear, dikoreksi pola musiman bila datanya setahun lebih. */
class ForecastService
{
    /** Pemakaian per bulan 24 bulan terakhir (penjualan, POS, dan pemakaian produksi). */
    public static function history(Product $p, int $months = 24): array
    {
        $start = now()->startOfMonth()->subMonths($months);
        $rows = StockMove::where('product_id', $p->id)->whereIn('kind', ['kirim', 'produksi_pakai', 'retur_jual'])->where('date', '>=', $start->format('Y-m-d'))
            ->get(['date', 'qty'])->groupBy(fn ($m) => $m->date->format('Y-m'))->map(fn ($g) => max(0, -$g->sum('qty')));
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $out[$start->copy()->addMonths($i)->format('Y-m')] = (float) ($rows[$start->copy()->addMonths($i)->format('Y-m')] ?? 0);
        }
        // Buang bulan kosong sebelum penjualan pertama.
        while ($out && reset($out) == 0) {
            array_shift($out);
        }

        return $out;
    }

    public static function product(Product $p, int $ahead = 3): array
    {
        $history = static::history($p);

        return ['riwayat' => $history, 'ramalan' => static::series(array_values($history), $ahead)];
    }

    /** @return float[] */
    public static function series(array $y, int $ahead): array
    {
        $n = count($y);
        if ($n === 0) {
            return array_fill(0, $ahead, 0.0);
        }
        if ($n < 3) {
            return array_fill(0, $ahead, round(array_sum($y) / $n, 2));
        }
        $sx = $n * ($n - 1) / 2;
        $sxx = ($n - 1) * $n * (2 * $n - 1) / 6;
        $sy = array_sum($y);
        $sxy = 0;
        foreach ($y as $x => $v) {
            $sxy += $x * $v;
        }
        $slope = ($n * $sxy - $sx * $sy) / ($n * $sxx - $sx * $sx);
        $intercept = ($sy - $slope * $sx) / $n;
        $season = array_fill(0, 12, 1.0);
        if ($n >= 12) {
            $ratios = [];
            foreach ($y as $x => $v) {
                $fit = $intercept + $slope * $x;
                $fit > 0 && $ratios[$x % 12][] = $v / $fit;
            }
            foreach ($ratios as $k => $r) {
                $season[$k] = array_sum($r) / count($r);
            }
        }
        $out = [];
        for ($i = 0; $i < $ahead; $i++) {
            $x = $n + $i;
            $out[] = round(max(0, ($intercept + $slope * $x) * $season[$x % 12]), 2);
        }

        return $out;
    }
}
