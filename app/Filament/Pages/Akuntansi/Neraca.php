<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;

class Neraca extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $slug = 'neraca';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 71;

    public static string $label = 'Neraca';

    protected array $uses = ['sampai', 'dimensi', 'buku'];

    public function tables(): array
    {
        $bs = FinancialReports::balanceSheet($this->sampai, $this->filters());
        $out = [];
        foreach (['aset' => 'Aset', 'kewajiban' => 'Kewajiban', 'ekuitas' => 'Ekuitas'] as $key => $name) {
            $out[] = static::row([$name, ''], true);
            foreach ($bs['bagian'][$key] as $r) {
                $out[] = static::row(['   '.trim($r['kode'].' '.$r['nama']), $r['nilai']], false, $r['id'] ? BukuBesar::getUrl(['akun' => $r['id'], 'sampai' => $this->sampai]) : null);
            }
            $out[] = static::row(['Jumlah '.strtolower($name), $bs['jumlah'][$key]], true);
        }
        $out[] = static::row(['Kewajiban + ekuitas', $bs['jumlah']['kewajiban'] + $bs['jumlah']['ekuitas']], true);
        $this->note = $bs['seimbang'] ? 'Neraca seimbang.' : 'Neraca tidak seimbang. Ini wajar bila disaring per cabang, pusat biaya, atau proyek.';

        return [['judul' => 'Neraca', 'kolom' => ['Akun', 'Saldo'], 'kanan' => [false, true], 'baris' => $out]];
    }
}
