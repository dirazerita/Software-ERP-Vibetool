<?php

namespace App\Filament\Pages\Akuntansi;

use App\Erp\ReportPage;
use App\Services\BookService;

class BandingkanStandar extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?string $slug = 'bandingkan-standar';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Standar akuntansi';

    public static int $order = 63;

    public static string $label = 'Bandingkan standar';

    protected array $uses = ['tanggal'];

    public function mount(): void
    {
        $this->dari ??= now()->startOfYear()->format('Y-m-d');
        parent::mount();
    }

    public function tables(): array
    {
        $rows = BookService::compare($this->dari, $this->sampai);
        $this->note = count($rows) > 1 ? 'Transaksi harian dicatat sekali di buku utama. Buku lain hanya menambahkan penyesuaiannya.' : 'Belum ada buku lain. Buat di Buku standar.';

        return [['judul' => 'Laba dan posisi keuangan', 'kolom' => ['Buku', 'Pendapatan', 'Laba usaha', 'Laba bersih', 'Aset', 'Kewajiban', 'Ekuitas'], 'kanan' => [false, true, true, true, true, true, true],
            'baris' => array_map(fn ($r) => static::row([$r['nama'], $r['pendapatan'], $r['laba_usaha'], $r['laba_bersih'], $r['aset'], $r['kewajiban'], $r['ekuitas']], ! $r['id'], LabaRugi::getUrl(['dari' => $this->dari, 'sampai' => $this->sampai, 'buku' => $r['id']])), $rows),
            'grafik' => ['jenis' => 'batang', 'judul' => 'Laba bersih menurut tiap buku', 'label' => array_column($rows, 'nama'), 'seri' => ['Laba bersih' => array_column($rows, 'laba_bersih')]]]];
    }
}
