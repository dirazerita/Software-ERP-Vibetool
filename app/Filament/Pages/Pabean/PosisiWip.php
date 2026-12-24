<?php

namespace App\Filament\Pages\Pabean;

use App\Erp\ReportPage;
use App\Services\CustomsService;

class PosisiWip extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $slug = 'posisi-wip';

    public static ?string $module = 'pabean';

    public static ?string $cluster_ = 'Laporan Bea Cukai';

    public static int $order = 22;

    public static string $label = 'Posisi barang dalam proses';

    protected array $uses = ['sampai'];

    public function mount(): void
    {
        parent::mount();
        CustomsService::log(static::$label);
    }

    public function tables(): array
    {
        $rows = CustomsService::wip($this->sampai);

        return [['judul' => static::$label, 'kolom' => ['No', 'Kode', 'Nama barang', 'Satuan', 'Jumlah', 'Perintah produksi'], 'kanan' => [true, false, false, false, true, false],
            'baris' => array_map(fn ($r, $i) => static::row([$i + 1, $r['kode'], $r['nama'], $r['satuan'], $r['jumlah'], $r['perintah']]), $rows, array_keys($rows))]];
    }
}
