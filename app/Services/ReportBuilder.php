<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\DocumentLine;
use App\Models\JournalLine;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Support\Perm;
use Closure;

/** Laporan buatan pengguna: pilih sumber, kelompok, silang, dan ukuran. */
class ReportBuilder
{
    public const MAX_ROWS = 50000;

    /** @return array<string, array{label: string, modul: string, data: Closure, kelompok: array, ukuran: array}> */
    protected static function sources(): array
    {
        $month = fn ($d) => $d?->format('Y-m') ?? '-';
        $lines = fn (string $type) => fn ($from, $to) => DocumentLine::with('document.partner', 'document.salesperson', 'document.branch', 'document.project', 'product.category')
            ->whereHas('document', fn ($q) => $q->where('type', $type)->where('is_dp', false)->whereIn('status', ['terbuka', 'selesai'])->whereBetween('date', [$from, $to]));
        $trade = fn (string $who) => [
            strtolower($who) => [$who, fn ($r) => $r->document->partner?->name], 'produk' => ['Produk', fn ($r) => $r->product?->name ?? $r->description], 'kategori' => ['Kategori produk', fn ($r) => $r->product?->category?->name],
            'bulan' => ['Bulan', fn ($r) => $month($r->document->date)], 'tanggal' => ['Tanggal', fn ($r) => $r->document->date->format('Y-m-d')], 'cabang' => ['Cabang', fn ($r) => $r->document->branch?->name], 'proyek' => ['Proyek', fn ($r) => $r->document->project?->name],
            'kota' => ['Kota', fn ($r) => $r->document->partner?->city], 'status' => ['Status', fn ($r) => config('erp.statuses')[$r->document->status] ?? $r->document->status],
        ];
        $amount = ['total' => ['Nilai tanpa pajak', fn ($r) => $r->total * $r->document->rate], 'qty' => ['Jumlah barang', fn ($r) => $r->qty * $r->factor], 'pajak' => ['Pajak', fn ($r) => $r->tax_amount * $r->document->rate], 'dokumen' => ['Banyak baris', fn () => 1]];

        return [
            'penjualan' => ['label' => 'Faktur penjualan', 'modul' => 'penjualan', 'data' => $lines('faktur_jual'), 'kelompok' => $trade('Pelanggan') + ['sales' => ['Sales', fn ($r) => $r->document->salesperson?->name], 'saluran' => ['Saluran', fn ($r) => $r->document->channel ?: 'Langsung']], 'ukuran' => $amount],
            'pesanan' => ['label' => 'Pesanan penjualan', 'modul' => 'penjualan', 'data' => $lines('pesanan_jual'), 'kelompok' => $trade('Pelanggan') + ['sales' => ['Sales', fn ($r) => $r->document->salesperson?->name]], 'ukuran' => $amount],
            'pembelian' => ['label' => 'Faktur pembelian', 'modul' => 'pembelian', 'data' => $lines('faktur_beli'), 'kelompok' => $trade('Pemasok'), 'ukuran' => $amount],
            'stok' => ['label' => 'Stok sekarang', 'modul' => 'persediaan', 'data' => fn () => Product::with('category', 'vendor')->where('type', 'stok')->where('is_active', true),
                'kelompok' => ['kategori' => ['Kategori', fn ($r) => $r->category?->name], 'produk' => ['Produk', fn ($r) => $r->name], 'pemasok' => ['Pemasok utama', fn ($r) => $r->vendor?->name]],
                'ukuran' => ['nilai' => ['Nilai stok', fn ($r) => $r->stock_value], 'qty' => ['Jumlah', fn ($r) => $r->qty_on_hand], 'produk' => ['Banyak produk', fn () => 1]]],
            'jurnal' => ['label' => 'Buku besar', 'modul' => 'akuntansi', 'data' => fn ($from, $to) => JournalLine::with('account', 'partner', 'costCenter', 'project', 'branch')->whereBetween('date', [$from, $to]),
                'kelompok' => ['akun' => ['Akun', fn ($r) => $r->account?->code.' '.$r->account?->name], 'tipe' => ['Tipe akun', fn ($r) => Ledger::TYPES[$r->account?->type] ?? '-'], 'bulan' => ['Bulan', fn ($r) => $month($r->date)], 'mitra' => ['Mitra', fn ($r) => $r->partner?->name], 'pusat' => ['Pusat biaya', fn ($r) => $r->costCenter?->name], 'proyek' => ['Proyek', fn ($r) => $r->project?->name], 'cabang' => ['Cabang', fn ($r) => $r->branch?->name]],
                'ukuran' => ['saldo' => ['Debit dikurangi kredit', fn ($r) => $r->debit - $r->credit], 'debit' => ['Debit', fn ($r) => $r->debit], 'kredit' => ['Kredit', fn ($r) => $r->credit]]],
            'pembayaran' => ['label' => 'Pembayaran', 'modul' => 'akuntansi', 'data' => fn ($from, $to) => Payment::with('partner', 'account')->where('status', 'posted')->whereBetween('date', [$from, $to]),
                'kelompok' => ['cara' => ['Cara bayar', fn ($r) => PaymentService::METHODS[$r->method] ?? $r->method], 'jenis' => ['Jenis', fn ($r) => $r->type === 'terima' ? 'Terima' : 'Bayar'], 'mitra' => ['Mitra', fn ($r) => $r->partner?->name], 'akun' => ['Kas/bank', fn ($r) => $r->account?->name], 'bulan' => ['Bulan', fn ($r) => $month($r->date)]],
                'ukuran' => ['jumlah' => ['Jumlah', fn ($r) => $r->amount * $r->rate], 'banyak' => ['Banyak transaksi', fn () => 1]]],
            'prospek' => ['label' => 'Prospek', 'modul' => 'crm', 'data' => fn ($from, $to) => Lead::with('leadStage', 'user')->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']),
                'kelompok' => ['tahap' => ['Tahap', fn ($r) => $r->leadStage?->name], 'sumber' => ['Sumber', fn ($r) => $r->source], 'penanggung' => ['Penanggung jawab', fn ($r) => $r->user?->name], 'bulan' => ['Bulan', fn ($r) => $month($r->created_at)], 'alasan' => ['Alasan kalah', fn ($r) => $r->lost_reason]],
                'ukuran' => ['nilai' => ['Perkiraan nilai', fn ($r) => $r->expected_revenue], 'banyak' => ['Banyak prospek', fn () => 1], 'peluang' => ['Peluang %', fn ($r) => $r->probability]]],
            'produksi' => ['label' => 'Produksi', 'modul' => 'manufaktur', 'data' => fn ($from, $to) => ProductionOrder::with('product')->where('status', '!=', 'batal')->whereBetween('planned_start', [$from, $to]),
                'kelompok' => ['produk' => ['Produk', fn ($r) => $r->product?->name], 'status' => ['Status', fn ($r) => ucfirst($r->status)], 'bulan' => ['Bulan', fn ($r) => $month($r->planned_start)]],
                'ukuran' => ['jadi' => ['Jumlah jadi', fn ($r) => $r->qty_produced], 'rencana' => ['Jumlah rencana', fn ($r) => $r->qty], 'gagal' => ['Jumlah gagal', fn ($r) => $r->qty_scrap], 'biaya' => ['Biaya', fn ($r) => $r->material_cost + $r->labor_cost + $r->overhead_cost + $r->subcontract_cost]]],
            'jam' => ['label' => 'Jam kerja proyek', 'modul' => 'proyek', 'data' => fn ($from, $to) => Timesheet::with('employee', 'project')->whereBetween('date', [$from, $to]),
                'kelompok' => ['proyek' => ['Proyek', fn ($r) => $r->project?->name], 'karyawan' => ['Karyawan', fn ($r) => $r->employee?->name], 'bulan' => ['Bulan', fn ($r) => $month($r->date)]],
                'ukuran' => ['jam' => ['Jam', fn ($r) => $r->hours], 'biaya' => ['Biaya', fn ($r) => $r->cost], 'tagihan' => ['Nilai tagihan', fn ($r) => $r->billable ? $r->hours * $r->rate : 0]]],
            'absensi' => ['label' => 'Absensi', 'modul' => 'sdm', 'data' => fn ($from, $to) => Attendance::with('employee.department')->whereBetween('date', [$from, $to]),
                'kelompok' => ['karyawan' => ['Karyawan', fn ($r) => $r->employee?->name], 'departemen' => ['Departemen', fn ($r) => $r->employee?->department?->name], 'status' => ['Status', fn ($r) => ucfirst($r->status)], 'bulan' => ['Bulan', fn ($r) => $month($r->date)]],
                'ukuran' => ['hari' => ['Banyak hari', fn () => 1], 'telat' => ['Menit terlambat', fn ($r) => $r->late_minutes], 'jam' => ['Jam kerja', fn ($r) => $r->worked_minutes / 60]]],
            'tiket' => ['label' => 'Tiket layanan', 'modul' => 'layanan', 'data' => fn ($from, $to) => Ticket::with('employee', 'partner')->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']),
                'kelompok' => ['status' => ['Status', fn ($r) => ucfirst($r->status)], 'prioritas' => ['Prioritas', fn ($r) => ucfirst($r->priority)], 'kategori' => ['Kategori', fn ($r) => $r->category], 'petugas' => ['Petugas', fn ($r) => $r->employee?->name], 'pelanggan' => ['Pelanggan', fn ($r) => $r->partner?->name], 'bulan' => ['Bulan', fn ($r) => $month($r->created_at)]],
                'ukuran' => ['banyak' => ['Banyak tiket', fn () => 1], 'jam' => ['Jam sampai selesai', fn ($r) => $r->resolved_at ? $r->created_at->diffInMinutes($r->resolved_at) / 60 : null], 'nilai' => ['Nilai kepuasan', fn ($r) => $r->rating]]],
        ];
    }

    /** Sumber yang boleh dilihat pengguna ini. */
    public static function available(): array
    {
        return array_map(fn ($s) => $s['label'], array_filter(static::sources(), fn ($s) => Perm::can($s['modul'])));
    }

    /** Label pilihan untuk satu sumber (tanpa fungsinya, supaya aman dikirim ke tampilan). */
    public static function source(string $key): array
    {
        $all = static::sources();
        $s = $all[$key] ?? $all['penjualan'];

        return ['label' => $s['label'], 'modul' => $s['modul'], 'kelompok' => array_map(fn ($g) => $g[0], $s['kelompok']), 'ukuran' => array_map(fn ($m) => $m[0], $s['ukuran'])];
    }

    public static function run(string $source, string $group, string $cross, string $measure, string $how, ?string $from, ?string $to): array
    {
        $s = static::sources()[$source] ?? null;
        if (! $s || ! Perm::can($s['modul'])) {
            return ['judul' => 'Tidak ada akses ke sumber ini', 'kolom' => ['Data'], 'kanan' => [false], 'baris' => [], 'grafik' => null];
        }
        [$groupLabel, $groupBy] = $s['kelompok'][$group] ?? reset($s['kelompok']);
        [$measureLabel, $value] = $s['ukuran'][$measure] ?? reset($s['ukuran']);
        $crossBy = $s['kelompok'][$cross][1] ?? null;
        $day = fn ($d, $default) => date('Y-m-d', strtotime((string) $d) ?: $default);
        $cells = [];
        $heads = [];
        $name = fn ($v) => ($v === null || $v === '') ? '(kosong)' : (string) $v;
        foreach ($s['data']($day($from, strtotime('first day of january')), $day($to, time()))->limit(self::MAX_ROWS)->lazy(1000) as $row) {
            $v = $value($row);
            if ($v === null) {
                continue;
            }
            $x = $crossBy ? $name($crossBy($row)) : '';
            $heads[$x] = true;
            $cells[$name($groupBy($row))][$x][] = (float) $v;
        }
        $calc = fn (array $v) => $v ? round(match ($how) {
            'avg' => array_sum($v) / count($v), 'count' => count($v), 'max' => max($v), 'min' => min($v), default => array_sum($v)
        }, 2) : 0;
        $heads = array_keys($heads);
        sort($heads);
        $rows = [];
        foreach ($cells as $label => $by) {
            $line = [(string) $label];
            foreach ($crossBy ? $heads : [] as $x) {
                $line[] = $calc($by[$x] ?? []);
            }
            $line[] = $calc(array_merge(...array_values($by)));
            $rows[] = ['sel' => $line, 'tebal' => false, 'url' => null];
        }
        $byTime = in_array($group, ['bulan', 'tanggal'], true);
        usort($rows, fn ($a, $b) => $byTime ? $a['sel'][0] <=> $b['sel'][0] : end($b['sel']) <=> end($a['sel']));
        $top = array_slice($rows, 0, 20);
        $money = $how !== 'count' && in_array($measure, ['total', 'pajak', 'nilai', 'saldo', 'debit', 'kredit', 'jumlah', 'biaya', 'tagihan'], true) && $source !== 'tiket';
        $chart = ['jenis' => 'batang', 'uang' => $money, 'label' => array_map(fn ($r) => $r['sel'][0], $top), 'seri' => []];
        if ($crossBy && count($heads) <= 6) {
            foreach ($heads as $i => $x) {
                $chart['seri'][(string) $x] = array_map(fn ($r) => $r['sel'][$i + 1], $top);
            }
        } else {
            $chart['seri'][$measureLabel] = array_map(fn ($r) => end($r['sel']), $top);
        }
        if ($rows && in_array($how, ['sum', 'count'], true)) {
            $all = ['Jumlah'];
            for ($i = 1; $i < count($rows[0]['sel']); $i++) {
                $all[] = round(array_sum(array_map(fn ($r) => $r['sel'][$i], $rows)), 2);
            }
            $rows[] = ['sel' => $all, 'tebal' => true, 'url' => null];
        }
        $columns = $crossBy ? [$groupLabel, ...array_map(strval(...), $heads), 'Jumlah'] : [$groupLabel, $measureLabel];

        return ['judul' => $s['label'].': '.$measureLabel.' per '.strtolower($groupLabel), 'kolom' => $columns, 'kanan' => [false, ...array_fill(0, count($columns) - 1, true)], 'baris' => $rows, 'grafik' => $rows ? $chart : null];
    }
}
