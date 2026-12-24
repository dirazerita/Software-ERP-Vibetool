<?php

namespace App\Filament\Pages\Laporan;

use App\Erp\DocumentResource;
use App\Erp\ReportPage;
use App\Services\AnomalyService;

class PeriksaTransaksi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $slug = 'periksa-transaksi';

    public static ?string $module = 'laporan';

    public static ?string $cluster_ = 'Analitik';

    public static int $order = 30;

    public static string $label = 'Transaksi tidak wajar';

    protected array $uses = [];

    protected string $note = 'Memeriksa 90 hari terakhir: faktur ganda, lonjakan harga beli, jual rugi, diskon besar, pembayaran tanpa faktur, stok minus, dan pembatalan berulang.';

    public function tables(): array
    {
        return [['judul' => 'Temuan', 'kolom' => ['Tingkat', 'Temuan', 'Rincian'], 'kanan' => [false, false, false], 'baris' => array_map(fn ($r) => static::row([ucfirst($r['tingkat']), $r['judul'], $r['rincian']], $r['tingkat'] === 'tinggi', $r['dokumen'] ? DocumentResource::link($r['dokumen']) : null), AnomalyService::scan())]];
    }
}
