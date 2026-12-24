<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;

class UmurPiutang extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?string $slug = 'umur-piutang';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 75;

    public static string $label = 'Umur piutang & hutang';

    protected array $uses = ['sampai', 'pilihan'];

    public function choiceLabel(): string
    {
        return 'Jenis';
    }

    public function choices(): array
    {
        return ['faktur_jual' => 'Piutang pelanggan', 'faktur_beli' => 'Hutang pemasok'];
    }

    public function tables(): array
    {
        $rows = FinancialReports::aging($this->pilihan === 'faktur_beli' ? 'faktur_beli' : 'faktur_jual', $this->sampai);
        $keys = ['belum', 'h30', 'h60', 'h90', 'lebih', 'total'];
        $out = array_map(fn ($r) => static::row([$r['nama'], ...array_map(fn ($k) => $r[$k] ?: '', $keys)]), $rows);
        $out[] = static::row(['Jumlah', ...array_map(fn ($k) => array_sum(array_column($rows, $k)), $keys)], true);
        $chart = ['jenis' => 'batang', 'label' => ['Belum tempo', '1-30', '31-60', '61-90', '> 90'], 'seri' => ['Jumlah' => array_map(fn ($k) => array_sum(array_column($rows, $k)), array_slice($keys, 0, 5))]];

        return [['judul' => $this->choices()[$this->pilihan] ?? 'Piutang pelanggan', 'kolom' => ['Nama', 'Belum tempo', '1-30 hari', '31-60 hari', '61-90 hari', '> 90 hari', 'Total'], 'kanan' => [false, true, true, true, true, true, true], 'baris' => $out, 'grafik' => $chart]];
    }
}
