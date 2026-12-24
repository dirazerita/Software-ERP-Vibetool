<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\FinancialReports;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;

class Konsolidasi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $slug = 'konsolidasi';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Laporan keuangan';

    public static int $order = 80;

    public static string $label = 'Konsolidasi perusahaan';

    protected string $note = 'Menggabungkan perusahaan ini dengan anak perusahaannya. Akun piutang dan hutang antar perusahaan (1202 dan 2105) dihapus dari gabungan. Atur induk perusahaan di Pengaturan > Perusahaan.';

    public static function canAccess(): bool
    {
        // Laporan ini memuat angka anak perusahaan, jadi pembukanya harus punya akses ke semuanya.
        return parent::canAccess() && (! Tenant::get() || Tenant::get()->children->every(fn ($c) => auth()->user()?->canAccessTenant($c) && Tenant::run($c, fn () => Perm::can('akuntansi'))));
    }

    public function tables(): array
    {
        $c = FinancialReports::consolidated(Tenant::require(), $this->dari, $this->sampai);
        $ids = array_keys($c['perusahaan']);
        $right = [false, ...array_fill(0, count($ids) + 1, true)];
        $build = function (array $data, array $names) use ($ids) {
            $out = [];
            foreach ($names as $key => $name) {
                $rows = $data[$key] ?? [];
                $out[] = static::row([$name, ...array_fill(0, count($ids) + 1, '')], true);
                foreach ($rows as $r) {
                    $out[] = static::row(['   '.$r['nama'], ...array_map(fn ($id) => $r['nilai'][$id] ?? 0, $ids), $r['total']]);
                }
                $out[] = static::row(['Jumlah '.strtolower($name), ...array_map(fn ($id) => array_sum(array_map(fn ($r) => $r['nilai'][$id] ?? 0, $rows)), $ids), array_sum(array_column($rows, 'total'))], true);
            }

            return $out;
        };
        abs($c['eliminasi']) > 1 && $this->note .= ' Perhatian: saldo antar perusahaan belum sama, selisih '.Rp::f($c['eliminasi']).'.';

        return [
            ['judul' => 'Neraca gabungan', 'kolom' => ['Akun', ...array_values($c['perusahaan']), 'Gabungan'], 'kanan' => $right, 'baris' => $build($c['neraca'], ['aset' => 'Aset', 'kewajiban' => 'Kewajiban', 'ekuitas' => 'Ekuitas'])],
            ['judul' => 'Laba rugi gabungan', 'kolom' => ['Akun', ...array_values($c['perusahaan']), 'Gabungan'], 'kanan' => $right, 'baris' => $build($c['labarugi'], ['pendapatan' => 'Pendapatan', 'hpp' => 'HPP', 'beban' => 'Beban', 'pendapatan_lain' => 'Pendapatan lain', 'beban_lain' => 'Beban lain'])],
        ];
    }
}
