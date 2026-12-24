<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\ReportPage;
use App\Services\ProductionService;

class LaporanOee extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bolt';

    protected static ?string $slug = 'laporan-oee';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 70;

    public static string $label = 'OEE pusat kerja';

    protected string $note = 'OEE = ketersediaan x kinerja x mutu, dihitung dari menit yang dicatat operator di Lantai produksi.';

    public function tables(): array
    {
        $rows = ProductionService::oee($this->dari, $this->sampai);

        return [['judul' => 'OEE', 'kolom' => ['Pusat kerja', 'Ketersediaan %', 'Kinerja %', 'Mutu %', 'OEE %', 'Menit kerja'], 'kanan' => [false, true, true, true, true, true], 'baris' => array_map(fn ($r) => static::row([$r['nama'], $r['ketersediaan'], $r['kinerja'], $r['mutu'], $r['oee'], $r['menit']]), $rows)]];
    }
}
