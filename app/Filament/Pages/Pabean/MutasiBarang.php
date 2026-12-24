<?php

namespace App\Filament\Pages\Pabean;

use App\Erp\ReportPage;
use App\Services\CustomsService;

class MutasiBarang extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $slug = 'mutasi-barang';

    public static ?string $module = 'pabean';

    public static ?string $cluster_ = 'Laporan Bea Cukai';

    public static int $order = 23;

    public static string $label = 'Mutasi barang';

    protected array $uses = ['tanggal'];

    public function mount(): void
    {
        parent::mount();
        CustomsService::log(static::$label);
    }

    public function choices(): array
    {
        return CustomsService::CATEGORIES;
    }

    public function choiceLabel(): string
    {
        return 'Golongan barang';
    }

    public function tables(): array
    {
        $key = isset(CustomsService::CATEGORIES[$this->pilihan]) ? $this->pilihan : 'bahan_baku';
        $rows = CustomsService::mutation($key, $this->dari, $this->sampai);

        return [['judul' => 'Mutasi '.mb_strtolower(CustomsService::CATEGORIES[$key]), 'kolom' => ['No', 'Kode', 'Nama barang', 'Satuan', 'Saldo awal', 'Pemasukan', 'Pengeluaran', 'Penyesuaian', 'Saldo akhir', 'Stock opname', 'Selisih', 'Keterangan'], 'kanan' => [true, false, false, false, true, true, true, true, true, true, true, false],
            'baris' => array_map(fn ($r, $i) => static::row([$i + 1, $r['kode'], $r['nama'], $r['satuan'], $r['awal'], $r['masuk'], $r['keluar'], $r['sesuai'], $r['akhir'], $r['opname'] ?? '', $r['selisih'] ?? '', $r['ket']]), $rows, array_keys($rows))]];
    }
}
