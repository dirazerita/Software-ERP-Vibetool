<?php

namespace App\Filament\Pages\Pembelian;

use App\Erp\ReportPage;
use App\Models\Partner;
use App\Services\PurchaseService;

class KinerjaPemasok extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?string $slug = 'kinerja-pemasok';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 71;

    public static string $label = 'Kinerja pemasok';

    protected array $uses = [];

    protected string $note = 'Nilai gabungan dari penilaian manual dan ketepatan tanggal kirim terhadap tanggal yang diminta di pesanan.';

    public function tables(): array
    {
        $out = [];
        foreach (Partner::where('is_vendor', true)->orderBy('name')->get() as $p) {
            $s = PurchaseService::score($p);
            $s['nilai'] !== null && $out[] = static::row([$p->name, $s['manual'] ?? '-', $s['tepat_waktu'] === null ? '-' : $s['tepat_waktu'].'%', $s['nilai']]);
        }
        usort($out, fn ($a, $b) => $b['sel'][3] <=> $a['sel'][3]);

        return [['judul' => 'Kinerja pemasok', 'kolom' => ['Pemasok', 'Penilaian (1-10)', 'Tepat waktu', 'Nilai akhir'], 'kanan' => [false, true, true, true], 'baris' => $out]];
    }
}
