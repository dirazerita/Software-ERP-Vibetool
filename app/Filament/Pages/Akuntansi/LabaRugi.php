<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;
use Carbon\Carbon;

class LabaRugi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-trending-up';

    protected static ?string $slug = 'laba-rugi';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 70;

    public static string $label = 'Laba rugi';

    protected array $uses = ['tanggal', 'dimensi', 'buku'];

    public function tables(): array
    {
        $now = FinancialReports::income($this->dari, $this->sampai, $this->filters());
        // Bandingkan dengan periode sebelumnya yang sama panjang.
        $days = Carbon::parse($this->dari)->diffInDays($this->sampai) + 1;
        $before = FinancialReports::income(Carbon::parse($this->dari)->subDays((int) $days)->format('Y-m-d'), Carbon::parse($this->dari)->subDay()->format('Y-m-d'), $this->filters());
        $old = [];
        foreach ($before['bagian'] as $rows) {
            foreach ($rows as $r) {
                $old[$r['id']] = $r;
            }
        }
        $sales = $now['jumlah']['pendapatan'] ?: null;
        $pct = fn ($v) => $sales ? round($v / $sales * 100, 1) : '';
        $out = [];
        $names = ['pendapatan' => 'Pendapatan', 'hpp' => 'Harga pokok penjualan', 'beban' => 'Beban usaha', 'pendapatan_lain' => 'Pendapatan lain', 'beban_lain' => 'Beban lain'];
        foreach ($names as $key => $name) {
            $rows = $now['bagian'][$key];
            foreach ($before['bagian'][$key] as $r) {
                in_array($r['id'], array_column($rows, 'id'), true) || $rows[] = ['nilai' => 0] + $r;
            }
            if ($rows) {
                $out[] = static::row([$name, '', '', ''], true);
                foreach ($rows as $r) {
                    $out[] = static::row(['   '.$r['kode'].' '.$r['nama'], $r['nilai'], $old[$r['id']]['nilai'] ?? 0, $pct($r['nilai'])], false, BukuBesar::getUrl(['akun' => $r['id'], 'dari' => $this->dari, 'sampai' => $this->sampai]));
                }
                $out[] = static::row(['Jumlah '.strtolower($name), $now['jumlah'][$key], $before['jumlah'][$key], $pct($now['jumlah'][$key])], true);
            }
            $key === 'hpp' && $out[] = static::row(['Laba kotor', $now['laba_kotor'], $before['laba_kotor'], $pct($now['laba_kotor'])], true);
            $key === 'beban' && $out[] = static::row(['Laba usaha', $now['laba_usaha'], $before['laba_usaha'], $pct($now['laba_usaha'])], true);
        }
        $out[] = static::row(['Laba bersih', $now['laba_bersih'], $before['laba_bersih'], $pct($now['laba_bersih'])], true);

        return [['judul' => 'Laba rugi', 'kolom' => ['Akun', 'Periode ini', 'Periode sebelumnya', '% penjualan'], 'kanan' => [false, true, true, true], 'baris' => $out]];
    }
}
