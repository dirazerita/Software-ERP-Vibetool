<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;

class NeracaSaldo extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $slug = 'neraca-saldo';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 73;

    public static string $label = 'Neraca saldo';

    protected array $uses = ['tanggal', 'dimensi', 'buku'];

    public function tables(): array
    {
        $rows = FinancialReports::trialBalance($this->dari, $this->sampai, $this->filters());
        $out = array_map(fn ($r) => static::row([$r['kode'], $r['nama'], $r['awal'], $r['debit'], $r['kredit'], $r['akhir']], false, BukuBesar::getUrl(['akun' => $r['id'], 'dari' => $this->dari, 'sampai' => $this->sampai])), $rows);
        $out[] = static::row(['', 'Jumlah', array_sum(array_column($rows, 'awal')), array_sum(array_column($rows, 'debit')), array_sum(array_column($rows, 'kredit')), array_sum(array_column($rows, 'akhir'))], true);

        return [['judul' => 'Neraca saldo', 'kolom' => ['Kode', 'Akun', 'Saldo awal', 'Debit', 'Kredit', 'Saldo akhir'], 'kanan' => [false, false, true, true, true, true], 'baris' => $out]];
    }
}
