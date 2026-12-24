<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMove;

class StockReports
{
    protected static function row(array $cells, bool $bold = false, ?string $url = null): array
    {
        return ['sel' => $cells, 'tebal' => $bold, 'url' => $url];
    }

    public static function onHand(?int $warehouseId): array
    {
        $qty = StockBalance::when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->groupBy('product_id')->selectRaw('product_id, SUM(qty) q')->toBase()->pluck('q', 'product_id');
        $out = [];
        $sum = 0;
        foreach (Product::with('category', 'unit')->where('type', 'stok')->orderBy('name')->get() as $p) {
            $q = (float) ($qty[$p->id] ?? 0);
            if (abs($q) < 0.0001 && ! $p->is_active) {
                continue;
            }
            $reserved = StockService::reserved($p->id, $warehouseId);
            $value = round($q * $p->cost, 2);
            $sum += $value;
            $out[] = static::row([$p->sku, $p->name, $p->category?->name, $q, $reserved ?: '', $q - $reserved, $p->unit?->code, $p->cost, $value], $p->min_stock > 0 && $q < $p->min_stock);
        }
        $out[] = static::row(['', 'Jumlah', '', '', '', '', '', '', $sum], true);

        return ['judul' => 'Stok saat ini (tebal = di bawah minimum)', 'kolom' => ['SKU', 'Produk', 'Kategori', 'Stok', 'Dipesan', 'Bisa dijual', 'Satuan', 'Modal', 'Nilai'], 'kanan' => [false, false, false, true, true, true, false, true, true], 'baris' => $out];
    }

    /** @return array<int, array{product: Product, bisa: float, pesan: float}> */
    protected static function shortages(): array
    {
        $out = [];
        foreach (Product::with('vendor')->where('type', 'stok')->where('is_active', true)->where('is_purchased', true)->get() as $p) {
            $available = $p->qty_on_hand - StockService::reserved($p->id) + StockService::incoming($p->id);
            if ($available < $p->min_stock || $available < 0) {
                $out[] = ['product' => $p, 'bisa' => $available, 'pesan' => max($p->min_stock - $available, (float) $p->reorder_qty)];
            }
        }

        return $out;
    }

    public static function reorder(): array
    {
        return ['judul' => 'Barang di bawah stok minimum', 'kolom' => ['SKU', 'Produk', 'Pemasok utama', 'Stok', 'Bisa dipakai', 'Minimum', 'Saran pesan', 'Waktu tunggu (hari)'], 'kanan' => [false, false, false, true, true, true, true, true],
            'baris' => array_map(fn ($r) => static::row([$r['product']->sku, $r['product']->name, $r['product']->vendor?->name, $r['product']->qty_on_hand, $r['bisa'], $r['product']->min_stock, $r['pesan'], $r['product']->lead_days]), static::shortages())];
    }

    public static function makeRequest(): Document
    {
        $rows = static::shortages();
        if (! $rows) {
            throw new BizException('Tidak ada barang yang perlu dipesan.');
        }

        return DocumentService::create('permintaan_beli', ['notes' => 'Otomatis dari laporan Perlu dipesan'], array_map(fn ($r) => ['product_id' => $r['product']->id, 'qty' => $r['pesan']], $rows));
    }

    public static function aging(): array
    {
        $out = [];
        $sold = StockMove::where('qty', '<', 0)->whereNotIn('kind', ['transfer', 'batal'])->where('date', '>=', now()->subDays(90)->format('Y-m-d'))->groupBy('product_id')->selectRaw('product_id, SUM(-value) v, SUM(-qty) q')->toBase()->get()->keyBy('product_id');
        foreach (Product::where('type', 'stok')->where('qty_on_hand', '>', 0)->get() as $p) {
            $layers = StockMove::where('product_id', $p->id)->where('remaining_qty', '>', 0)->get(['date', 'remaining_qty']);
            $total = $layers->sum('remaining_qty');
            $age = $total > 0 ? $layers->sum(fn ($l) => $l->remaining_qty * $l->date->diffInDays(now())) / $total : 0;
            $s = $sold[$p->id] ?? null;
            $turn = $s && $p->stock_value > 0 ? round($s->v * 365 / 90 / $p->stock_value, 1) : 0;
            $out[] = static::row([$p->sku, $p->name, $p->qty_on_hand, $p->stock_value, (int) $age, $s ? (float) $s->q : 0, $turn, $s ? (int) round($p->qty_on_hand / ($s->q / 90)) : '', $s ? ($turn < 2 ? 'Lambat' : 'Lancar') : 'Stok mati'], ! $s);
        }
        usort($out, fn ($a, $b) => $b['sel'][4] <=> $a['sel'][4]);

        return ['judul' => 'Umur dan perputaran', 'kolom' => ['SKU', 'Produk', 'Stok', 'Nilai', 'Umur rata-rata (hari)', 'Keluar 90 hari', 'Putaran/tahun', 'Cukup untuk (hari)', 'Status'], 'kanan' => [false, false, true, true, true, true, true, true, false], 'baris' => $out];
    }

    public static function forecast(): array
    {
        $out = [];
        $chart = null;
        foreach (Product::where('type', 'stok')->where('is_active', true)->get() as $p) {
            $f = ForecastService::product($p, 3);
            if (! $f['riwayat']) {
                continue;
            }
            $recent = array_slice($f['riwayat'], -3, 3, true);
            $out[] = static::row([$p->sku, $p->name, round(array_sum($recent) / count($recent), 1), ...$f['ramalan'], $p->qty_on_hand, max(0, round(array_sum($f['ramalan']) - $p->qty_on_hand, 1)) ?: '']);
            if (! $chart || array_sum($f['riwayat']) > $chart['jumlah']) {
                $labels = [...array_keys($f['riwayat']), ...array_map(fn ($i) => now()->startOfMonth()->addMonths($i)->format('Y-m'), [0, 1, 2])];
                $chart = ['jumlah' => array_sum($f['riwayat']), 'jenis' => 'garis', 'uang' => false, 'judul' => $p->name, 'label' => $labels, 'seri' => ['Terjual' => [...array_values($f['riwayat']), null, null, null], 'Ramalan' => [...array_fill(0, count($f['riwayat']), null), ...$f['ramalan']]]];
            }
        }
        usort($out, fn ($a, $b) => $b['sel'][2] <=> $a['sel'][2]);
        $m = fn (int $i) => now()->startOfMonth()->addMonths($i)->format('m/Y');

        return [['judul' => 'Ramalan 3 bulan', 'kolom' => ['SKU', 'Produk', 'Rata-rata 3 bulan', $m(0), $m(1), $m(2), 'Stok', 'Perlu tambahan'], 'kanan' => [false, false, true, true, true, true, true, true], 'baris' => $out, 'grafik' => $chart]];
    }

    public static function expiring(): array
    {
        $rows = Lot::with('product')->whereNotNull('expired_at')->where('expired_at', '<=', now()->addDays(90)->format('Y-m-d'))->orderBy('expired_at')->get()
            ->map(fn ($l) => [$l, StockService::onHand($l->product_id, null, null, $l->id)])->filter(fn ($x) => $x[1] > 0);

        return ['judul' => 'Kedaluwarsa dalam 90 hari', 'kolom' => ['Produk', 'Lot', 'Kedaluwarsa', 'Sisa hari', 'Stok', 'Nilai'], 'kanan' => [false, false, false, true, true, true],
            'baris' => $rows->map(fn ($x) => static::row([$x[0]->product?->name, $x[0]->number, $x[0]->expired_at->format('d/m/Y'), (int) now()->startOfDay()->diffInDays($x[0]->expired_at, false), $x[1], round($x[1] * $x[0]->product->cost, 2)], $x[0]->expired_at < now()))->values()->all()];
    }
}
