<?php

namespace App\Filament\Pages\Lingkungan;

use App\Erp\ReportPage;
use App\Filament\Resources\Lingkungan\IncidentResource;
use App\Services\SafetyService;
use App\Support\Rp;

class KinerjaK3 extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static ?string $slug = 'kinerja-k3';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Keselamatan kerja';

    public static int $order = 29;

    public static string $label = 'Kinerja K3';

    protected array $uses = ['tanggal'];

    public function mount(): void
    {
        $this->dari ??= now()->startOfYear()->format('Y-m-d');
        parent::mount();
    }

    public function tables(): array
    {
        $r = SafetyService::rates($this->dari, $this->sampai);
        $this->note = ($r['aman_sejak'] === null ? 'Belum pernah ada cedera yang membuat karyawan tidak masuk.' : $r['aman_sejak'].' hari tanpa cedera yang membuat karyawan tidak masuk.').($r['perkiraan'] ? ' Jam kerja masih perkiraan karena belum ada absensi.' : '');
        $out = [
            ['judul' => 'Angka kecelakaan', 'kolom' => ['Ukuran', 'Nilai'], 'kanan' => [false, true], 'baris' => [
                static::row(['Jam kerja', $r['jam']]), static::row(['Hari kerja hilang', $r['hari_hilang']]),
                static::row(['Angka kekerapan (per 1 juta jam)', $r['kekerapan']], true), static::row(['Angka keparahan (per 1 juta jam)', $r['keparahan']], true), static::row(['Semua cedera tercatat (TRIR, per '.Rp::n($r['dasar']).' jam)', $r['trir']], true),
            ]],
            ['judul' => 'Kejadian', 'kolom' => ['Jenis', 'Jumlah'], 'kanan' => [false, true], 'baris' => array_map(fn ($k, $n) => static::row([SafetyService::KINDS[$k], $n]), array_keys($r['jumlah']), $r['jumlah'])],
        ];
        $late = SafetyService::unreported();
        $late->isNotEmpty() && $out[] = ['judul' => 'Belum dicatat pelaporannya ke Disnaker', 'kolom' => ['Nomor', 'Kejadian', 'Karyawan', 'Batas lapor'], 'kanan' => [false, false, false, false],
            'baris' => $late->map(fn ($i) => static::row([$i->number, $i->occurred_at->format('d/m/Y H:i'), $i->employee?->name, $i->occurred_at->copy()->addHours(48)->format('d/m/Y H:i')], $i->occurred_at->copy()->addHours(48) < now(), IncidentResource::getUrl('view', ['record' => $i])))->all()];
        if ($waste = SafetyService::waste()) {
            $out[] = ['judul' => 'Limbah di tempat simpan', 'kolom' => ['Limbah', 'Kode', 'Sisa', 'Satuan', 'Sejak', 'Sisa hari simpan'], 'kanan' => [false, false, true, false, false, true],
                'baris' => array_map(fn ($w) => static::row([$w['nama'], $w['kode'], $w['sisa'], $w['satuan'], $w['sejak']->format('d/m/Y'), $w['batas'] ?? ''], $w['batas'] !== null && $w['batas'] <= 14), $waste)];
        }

        return $out;
    }
}
