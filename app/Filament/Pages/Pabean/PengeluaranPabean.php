<?php

namespace App\Filament\Pages\Pabean;

use App\Erp\ReportPage;
use App\Filament\Resources\Pabean\CustomsDocumentResource;
use App\Services\CustomsService;

class PengeluaranPabean extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-on-square';

    protected static ?string $slug = 'pengeluaran-pabean';

    public static ?string $module = 'pabean';

    public static ?string $cluster_ = 'Laporan Bea Cukai';

    public static int $order = 21;

    public static string $label = 'Pengeluaran barang';

    protected array $uses = ['tanggal'];

    public function mount(): void
    {
        parent::mount();
        CustomsService::log(static::$label);
    }

    public function tables(): array
    {
        $rows = CustomsService::byDocument('keluar', $this->dari, $this->sampai)->values();

        return [['judul' => static::$label, 'kolom' => ['No', 'Jenis', 'Nomor pabean', 'Tanggal pabean', 'Nomor bukti', 'Tanggal bukti', 'Penerima', 'Kode', 'Nama barang', 'Satuan', 'Jumlah', 'Mata uang', 'Nilai'], 'kanan' => [true, false, false, false, false, false, false, false, false, false, true, false, true],
            'baris' => $rows->map(function ($l, $i) {
                $d = $l->customsDocument;

                return static::row([$i + 1, $d->doc_type, $d->registration_number, $d->registration_date->format('d/m/Y'), $d->proof_number, $d->proof_date->format('d/m/Y'), $d->partner?->name, $l->product?->sku, $l->product?->name, $l->product?->unit?->name, $l->qty, $d->currency, $l->value], false, CustomsDocumentResource::getUrl('view', ['record' => $d]));
            })->all()]];
    }
}
