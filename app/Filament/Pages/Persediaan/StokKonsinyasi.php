<?php

namespace App\Filament\Pages\Persediaan;

use App\Erp\ReportPage;
use App\Services\ConsignmentService;

class StokKonsinyasi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $slug = 'stok-konsinyasi';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Konsinyasi';

    public static int $order = 41;

    public static string $label = 'Stok konsinyasi';

    protected array $uses = [];

    public function tables(): array
    {
        $out = ConsignmentService::atPartners();
        $in = ConsignmentService::received();

        return [
            ['judul' => 'Barang kita di toko mitra', 'kolom' => ['Mitra', 'Produk', 'Jumlah', 'Nilai pokok', 'Nilai jual'], 'kanan' => [false, false, true, true, true],
                'baris' => [...array_map(fn ($r) => static::row([$r['mitra'], $r['produk'], $r['qty'], $r['nilai'], $r['jual']]), $out), ...($out ? [static::row(['Jumlah', '', '', array_sum(array_column($out, 'nilai')), array_sum(array_column($out, 'jual'))], true)] : [])]],
            ['judul' => 'Barang titipan mitra di toko kita', 'kolom' => ['Mitra', 'Produk', 'Sisa stok', 'Terjual, belum disetor', 'Perkiraan setoran'], 'kanan' => [false, false, true, true, true],
                'baris' => array_map(fn ($r) => static::row([$r['mitra'], $r['produk'], $r['stok'], $r['belum'], $r['hutang']]), $in)],
        ];
    }
}
