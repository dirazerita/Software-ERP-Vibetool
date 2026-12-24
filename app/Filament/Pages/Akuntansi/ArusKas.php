<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;

class ArusKas extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-up-down';

    protected static ?string $slug = 'arus-kas';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 72;

    public static string $label = 'Arus kas';

    public function tables(): array
    {
        $cf = FinancialReports::cashFlow($this->dari, $this->sampai);
        $out = [static::row(['Saldo kas awal', $cf['awal']], true)];
        foreach (['operasi' => 'Aktivitas operasi', 'investasi' => 'Aktivitas investasi', 'pendanaan' => 'Aktivitas pendanaan'] as $key => $name) {
            $out[] = static::row([$name, ''], true);
            foreach ($cf['bagian'][$key] as $r) {
                $out[] = static::row(['   '.$r['nama'], $r['nilai']]);
            }
            $out[] = static::row(['Jumlah '.strtolower($name), $cf['jumlah'][$key]], true);
        }
        $out[] = static::row(['Kenaikan/penurunan kas', $cf['bersih']], true);
        $out[] = static::row(['Saldo kas akhir', $cf['akhir']], true);

        return [['judul' => 'Arus kas (metode langsung)', 'kolom' => ['Uraian', 'Nilai'], 'kanan' => [false, true], 'baris' => $out]];
    }
}
