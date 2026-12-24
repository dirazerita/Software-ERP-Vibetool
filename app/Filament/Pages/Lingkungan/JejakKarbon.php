<?php

namespace App\Filament\Pages\Lingkungan;

use App\Erp\ReportPage;
use App\Models\EmissionTarget;
use App\Services\CarbonService;
use App\Support\Rp;

class JejakKarbon extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $slug = 'jejak-karbon';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Emisi karbon';

    public static int $order = 9;

    public static string $label = 'Jejak karbon';

    protected array $uses = ['tanggal'];

    public function mount(): void
    {
        $this->dari ??= now()->startOfYear()->format('Y-m-d');
        parent::mount();
    }

    public function tables(): array
    {
        $s = CarbonService::summary($this->dari, $this->sampai);
        $year = (int) substr($this->sampai, 0, 4);
        $target = (float) EmissionTarget::where('year', $year)->value('co2e');
        $year0 = CarbonService::summary($year.'-01-01', $this->sampai)['bersih'];
        $this->note = 'Angka dalam ton setara karbon dioksida (CO2e).'.($target > 0 ? ' Batas '.$year.': '.Rp::n($target, 1).' ton, terpakai '.Rp::n($year0 / $target * 100, 1).'%.' : '');
        $pct = fn ($v) => $s['total'] > 0 ? round($v / $s['total'] * 100, 1) : 0;
        $rows = [];
        foreach (CarbonService::SCOPES as $k => $name) {
            $rows[] = static::row([$name, round($s['cakupan'][$k], 3), $pct($s['cakupan'][$k])]);
        }
        $rows[] = static::row(['Jumlah emisi', round($s['total'], 3), $s['total'] > 0 ? 100 : 0], true);
        $s['kredit'] && $rows[] = static::row(['Kredit karbon yang dipakai', -round($s['kredit'], 3), '']);
        $s['kredit'] && $rows[] = static::row(['Emisi bersih', round($s['bersih'], 3), ''], true);
        $s['intensitas'] !== null && $rows[] = static::row(['Emisi per Rp1 juta penjualan (kg)', round($s['intensitas'], 3), '']);
        $months = array_keys($s['bulan']);
        $series = [];
        foreach ([1, 2, 3] as $k) {
            $series['Cakupan '.$k] = array_map(fn ($m) => round($s['bulan'][$m][$k] ?? 0, 3), $months);
        }

        return [
            ['judul' => 'Emisi menurut cakupan', 'kolom' => ['Cakupan', 'Ton CO2e', '%'], 'kanan' => [false, true, true], 'baris' => $rows, 'grafik' => $months ? ['jenis' => 'batang', 'uang' => false, 'judul' => 'Emisi per bulan (ton CO2e)', 'label' => $months, 'seri' => $series] : null],
            ['judul' => 'Emisi menurut kategori', 'kolom' => ['Kategori', 'Ton CO2e', '%'], 'kanan' => [false, true, true], 'baris' => array_map(fn ($k, $v) => static::row([CarbonService::CATEGORIES[$k] ?? $k, round($v, 3), $pct($v)]), array_keys($s['kategori']), $s['kategori'])],
        ];
    }
}
