<?php

namespace App\Services;

use App\Erp\DocumentResource;
use App\Models\DocumentLine;
use Illuminate\Support\Collection;

class TradeReports
{
    public const GROUPS_SALES = ['bulan' => 'Bulan', 'hari' => 'Hari', 'pelanggan' => 'Pelanggan', 'produk' => 'Produk', 'kategori' => 'Kategori', 'sales' => 'Sales', 'cabang' => 'Cabang', 'kota' => 'Kota', 'saluran' => 'Saluran'];

    public const GROUPS_PURCHASE = ['pemasok' => 'Pemasok', 'produk' => 'Produk', 'kategori' => 'Kategori', 'bulan' => 'Bulan'];

    protected static function lines(array $types, string $from, string $to): Collection
    {
        return DocumentLine::with(['document.partner', 'document.salesperson', 'document.branch', 'product.category', 'sourceLine'])
            ->whereHas('document', fn ($q) => $q->whereIn('type', $types)->where('is_dp', false)->whereIn('status', ['terbuka', 'selesai'])->whereBetween('date', [$from, $to]))->get();
    }

    protected static function key(DocumentLine $l, string $group): string
    {
        $d = $l->document;

        return (string) match ($group) {
            'hari' => $d->date->format('Y-m-d'),
            'pelanggan', 'pemasok' => $d->partner?->name,
            'produk' => $l->product ? $l->product->sku.' '.$l->product->name : $l->description,
            'kategori' => $l->product?->category?->name ?? 'Tanpa kategori',
            'sales' => $d->salesperson?->name ?? 'Tanpa sales',
            'cabang' => $d->branch?->name ?? 'Tanpa cabang',
            'kota' => $d->partner?->city ?: 'Tidak diisi',
            'saluran' => ['pos' => 'Kasir', 'toko' => 'Toko online'][$d->channel] ?? ($d->channel ?: 'Langsung'),
            default => $d->date->format('Y-m'),
        };
    }

    public static function sales(string $from, string $to, string $group): array
    {
        $group = isset(self::GROUPS_SALES[$group]) ? $group : 'bulan';
        // HPP untuk faktur yang barangnya keluar lewat surat jalan diambil dari baris surat jalannya.
        $lines = static::lines(['faktur_jual', 'retur_jual'], $from, $to);
        $shipped = DocumentLine::whereIn('source_line_id', $lines->pluck('source_line_id')->filter()->unique())->where('cost', '>', 0)->whereHas('document', fn ($q) => $q->where('type', 'pengiriman')->where('status', 'selesai'))->get()->groupBy('source_line_id');
        $rows = [];
        foreach ($lines as $l) {
            $sign = $l->document->type === 'retur_jual' ? -1 : 1;
            $unit = $l->cost ?: ($l->sourceLine?->cost ?: ($shipped->get($l->source_line_id)?->avg('cost') ?? 0));
            $key = static::key($l, $group);
            $rows[$key] ??= ['qty' => 0, 'nilai' => 0, 'hpp' => 0, 'faktur' => []];
            $rows[$key]['qty'] += $sign * $l->qty * $l->factor;
            $rows[$key]['nilai'] += $sign * $l->total * $l->document->rate;
            $rows[$key]['hpp'] += $sign * $unit * $l->qty * $l->factor;
            $rows[$key]['faktur'][$l->document_id] = true;
        }
        in_array($group, ['bulan', 'hari'], true) ? ksort($rows) : uasort($rows, fn ($a, $b) => $b['nilai'] <=> $a['nilai']);
        $total = array_sum(array_column($rows, 'nilai'));
        $make = fn ($name, $r, $n, $bold = false) => ['sel' => [$name, $n, $r['qty'], round($r['nilai'], 2), round($r['hpp'], 2), round($r['nilai'] - $r['hpp'], 2), $r['nilai'] ? round(($r['nilai'] - $r['hpp']) / $r['nilai'] * 100, 1) : '', $total ? round($r['nilai'] / $total * 100, 1) : ''], 'tebal' => $bold, 'url' => null];
        $out = [];
        foreach ($rows as $name => $r) {
            $out[] = $make($name, $r, count($r['faktur']));
        }
        $out[] = $make('Jumlah', ['qty' => array_sum(array_column($rows, 'qty')), 'nilai' => $total, 'hpp' => array_sum(array_column($rows, 'hpp'))], $lines->pluck('document_id')->unique()->count(), true);
        $top = array_slice($rows, 0, 15, true);

        return ['judul' => 'Penjualan bersih per '.strtolower(self::GROUPS_SALES[$group]).' (tanpa pajak)', 'kolom' => [self::GROUPS_SALES[$group], 'Dokumen', 'Jumlah', 'Penjualan', 'Modal', 'Laba kotor', 'Margin %', 'Porsi %'], 'kanan' => [false, true, true, true, true, true, true, true], 'baris' => $out,
            'grafik' => $rows ? ['jenis' => 'batang', 'label' => array_map(strval(...), array_keys($top)), 'seri' => ['Penjualan' => array_map(fn ($r) => round($r['nilai']), array_values($top)), 'Laba kotor' => array_map(fn ($r) => round($r['nilai'] - $r['hpp']), array_values($top))]] : null];
    }

    public static function purchases(string $from, string $to, string $group): array
    {
        $group = isset(self::GROUPS_PURCHASE[$group]) ? $group : 'pemasok';
        $rows = [];
        foreach (static::lines(['faktur_beli', 'retur_beli'], $from, $to) as $l) {
            $sign = $l->document->type === 'retur_beli' ? -1 : 1;
            $key = static::key($l, $group);
            $rows[$key] ??= ['qty' => 0, 'nilai' => 0];
            $rows[$key]['qty'] += $sign * $l->qty * $l->factor;
            $rows[$key]['nilai'] += $sign * $l->total * $l->document->rate;
        }
        $group === 'bulan' ? ksort($rows) : uasort($rows, fn ($a, $b) => $b['nilai'] <=> $a['nilai']);
        $total = array_sum(array_column($rows, 'nilai'));
        $out = [];
        foreach ($rows as $name => $r) {
            $out[] = ['sel' => [$name, $r['qty'], $r['nilai'], $total ? round($r['nilai'] / $total * 100, 1) : ''], 'tebal' => false, 'url' => null];
        }
        $out[] = ['sel' => ['Jumlah', '', $total, ''], 'tebal' => true, 'url' => null];

        return ['judul' => 'Pembelian per '.strtolower(self::GROUPS_PURCHASE[$group]), 'kolom' => [self::GROUPS_PURCHASE[$group], 'Jumlah', 'Nilai', 'Porsi %'], 'kanan' => [false, true, true, true], 'baris' => $out,
            'grafik' => $rows ? ['jenis' => 'batang', 'label' => array_map(strval(...), array_keys(array_slice($rows, 0, 15, true))), 'seri' => ['Pembelian' => array_map(fn ($r) => round($r['nilai']), array_values(array_slice($rows, 0, 15, true)))]] : null];
    }

    public static function backorders(string $type): array
    {
        $rows = DocumentLine::with('document.partner', 'product')->whereNotNull('product_id')->whereColumn('qty_done', '<', 'qty')->whereHas('document', fn ($q) => $q->where('type', $type)->where('status', 'terbuka'))->get()
            ->filter(fn ($l) => in_array($l->product?->type, ['stok', 'paket'], true))->sortBy(fn ($l) => $l->document->due_date ?? $l->document->date);

        return ['judul' => $type === 'pesanan_jual' ? 'Barang yang belum dikirim' : 'Barang yang belum datang', 'kolom' => ['Pesanan', 'Tanggal', 'Dibutuhkan', $type === 'pesanan_jual' ? 'Pelanggan' : 'Pemasok', 'Produk', 'Dipesan', 'Sudah', 'Sisa', 'Stok ada'], 'kanan' => [false, false, false, false, false, true, true, true, true],
            'baris' => $rows->map(fn ($l) => ['sel' => [$l->document->number, $l->document->date->format('d/m/Y'), $l->document->due_date?->format('d/m/Y'), $l->document->partner?->name, $l->product->name, $l->qty, $l->qty_done, $l->qty - $l->qty_done, $l->product->qty_on_hand], 'tebal' => (bool) ($l->document->due_date && $l->document->due_date < now()->startOfDay()), 'url' => DocumentResource::link($l->document)])->values()->all()];
    }
}
