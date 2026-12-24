<?php

namespace App\Filament\Pages\Pabean;

use App\Erp\ReportPage;
use App\Services\CustomsService;
use App\Services\DocumentService;

class BelumPabean extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static ?string $slug = 'belum-dokumen-pabean';

    public static ?string $module = 'pabean';

    public static ?string $cluster_ = 'Dokumen pabean';

    public static int $order = 11;

    public static string $label = 'Belum ada dokumen pabean';

    protected array $uses = ['tanggal'];

    public function mount(): void
    {
        parent::mount();
        CustomsService::log(static::$label);
    }

    public function tables(): array
    {
        return [['judul' => static::$label, 'kolom' => ['Tanggal', 'Jenis', 'Nomor', 'Mitra', 'Nilai'], 'kanan' => [false, false, false, false, true],
            'baris' => CustomsService::missing($this->dari, $this->sampai)->map(fn ($d) => static::row([$d->date->format('d/m/Y'), DocumentService::label($d->type), $d->number, $d->partner?->name, $d->total * $d->rate]))->all()]];
    }
}
