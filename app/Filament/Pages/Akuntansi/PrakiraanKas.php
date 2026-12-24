<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;

class PrakiraanKas extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $slug = 'prakiraan-kas';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 78;

    public static string $label = 'Prakiraan kas';

    protected array $uses = [];

    protected string $note = 'Dihitung dari jatuh tempo piutang dan hutang, langganan, dan gaji karyawan aktif. Tagihan yang sudah lewat tempo dianggap masuk minggu ini.';

    public function tables(): array
    {
        $rows = FinancialReports::cashForecast();

        return [['judul' => 'Prakiraan 12 minggu ke depan', 'kolom' => ['Minggu mulai', 'Masuk', 'Keluar', 'Saldo'], 'kanan' => [false, true, true, true], 'baris' => array_map(fn ($r) => static::row([$r['label'], $r['masuk'], $r['keluar'], $r['saldo']]), $rows),
            'grafik' => ['jenis' => 'garis', 'label' => array_column($rows, 'label'), 'seri' => ['Saldo kas' => array_column($rows, 'saldo')]]]];
    }
}
