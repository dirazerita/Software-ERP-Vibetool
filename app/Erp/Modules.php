<?php

namespace App\Erp;

use App\Services\StudioService;
use App\Support\Perm;

/** Daftar modul di layar utama dan menu samping. */
class Modules
{
    /** kunci => [nama, ikon, warna, modul hak akses, keterangan singkat] */
    public const ALL = [
        'crm' => ['CRM', 'heroicon-o-user-plus', '#db2777', 'crm', 'Prospek, tindak lanjut, kampanye'],
        'penjualan' => ['Penjualan', 'heroicon-o-shopping-bag', '#0d9488', 'penjualan', 'Penawaran sampai faktur'],
        'pos' => ['Kasir', 'heroicon-o-calculator', '#ea580c', 'pos', 'POS, shift, loyalti'],
        'pembelian' => ['Pembelian', 'heroicon-o-shopping-cart', '#7c3aed', 'pembelian', 'Permintaan, RFQ, PO, faktur'],
        'persediaan' => ['Persediaan', 'heroicon-o-cube', '#ca8a04', 'persediaan', 'Produk, gudang, lot, opname'],
        'manufaktur' => ['Manufaktur', 'heroicon-o-cog-6-tooth', '#475569', 'manufaktur', 'BOM, MRP, produksi, mutu'],
        'akuntansi' => ['Akuntansi', 'heroicon-o-banknotes', '#16a34a', 'akuntansi', 'Kas, bank, pajak, laporan'],
        'sdm' => ['SDM', 'heroicon-o-identification', '#2563eb', 'sdm', 'Karyawan, absensi, rekrutmen'],
        'penggajian' => ['Penggajian', 'heroicon-o-wallet', '#0891b2', 'penggajian', 'Gaji, BPJS, PPh 21, THR'],
        'proyek' => ['Proyek', 'heroicon-o-clipboard-document-list', '#9333ea', 'proyek', 'Tugas, RAB, termin, Gantt'],
        'layanan' => ['Layanan', 'heroicon-o-wrench-screwdriver', '#dc2626', 'layanan', 'Tiket, servis, sewa, armada'],
        'dokumen' => ['Dokumen', 'heroicon-o-folder-open', '#65a30d', 'dokumen', 'Berkas, kontrak, tanda tangan'],
        'pabean' => ['Kawasan berikat', 'heroicon-o-globe-asia-australia', '#0369a1', 'pabean', 'Dokumen pabean dan laporan Bea Cukai'],
        'lingkungan' => ['Emisi & K3', 'heroicon-o-shield-check', '#15803d', 'lingkungan', 'Jejak karbon, insiden, izin kerja'],
        'studio' => ['Studio', 'heroicon-o-puzzle-piece', '#be185d', 'studio', 'Aplikasi buatan sendiri tanpa kode'],
        'laporan' => ['Laporan', 'heroicon-o-chart-bar', '#4f46e5', 'laporan', 'Laporan kustom dan analitik'],
        'pengaturan' => ['Pengaturan', 'heroicon-o-adjustments-horizontal', '#57534e', 'pengaturan', 'Pengguna, peran, otomasi'],
    ];

    public static function visible(): array
    {
        return array_filter(self::ALL, fn ($m, $k) => Perm::can($m[3]) || ($k === 'studio' && StudioService::mine()->isNotEmpty()), ARRAY_FILTER_USE_BOTH);
    }

    /** Modul halaman yang sedang dibuka, dibaca dari nama rute. */
    public static function current(): ?string
    {
        $name = request()->route()?->getName() ?? '';
        if (str_starts_with($name, 'filament.')) {
            foreach (filament()->getCurrentPanel()?->getResources() ?? [] as $resource) {
                if (str_starts_with($name, $resource::getRouteBaseName().'.')) {
                    return static::remember($resource::$module ?? null);
                }
            }
            foreach (filament()->getCurrentPanel()?->getPages() ?? [] as $page) {
                if ($name === $page::getRouteName()) {
                    return static::remember($page::$module ?? null);
                }
            }

            return static::remember(null);
        }

        return session('erp.modul');
    }

    protected static function remember(?string $module): ?string
    {
        session(['erp.modul' => $module]);

        return $module;
    }

    /** Semua halaman dan resource milik satu modul, sudah tersaring hak akses. */
    public static function entries(string $module): array
    {
        $panel = filament()->getCurrentOrDefaultPanel();
        $out = [];
        foreach ([...$panel->getPages(), ...$panel->getResources()] as $class) {
            if (($class::$module ?? null) === $module && $class::canAccess() && ($class::$menu ?? true)) {
                $out[] = $class;
            }
        }
        usort($out, fn ($a, $b) => [$a::$order ?? 50, $a::getNavigationLabel()] <=> [$b::$order ?? 50, $b::getNavigationLabel()]);

        return $out;
    }

    public static function url(string $module): ?string
    {
        $first = static::entries($module)[0] ?? null;

        return $first ? $first::getUrl() : null;
    }
}
