<?php

namespace App\Filament\Pages\Manufaktur;

use App\Erp\ReportPage;
use App\Exceptions\BizException;
use App\Models\ProductionOrder;
use App\Services\ProductionService;

class BiayaProduksi extends ReportPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $slug = 'biaya-produksi';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 72;

    public static string $label = 'Biaya produksi';

    public function tables(): array
    {
        $rows = ProductionOrder::with('product', 'bom')->where('status', 'selesai')->whereBetween('finished_at', [$this->dari.' 00:00:00', $this->sampai.' 23:59:59'])->get();
        $out = $rows->map(function ($o) {
            try {
                $std = $o->bom ? ProductionService::cost($o->bom)['per_unit'] : null;
            } catch (BizException) {
                $std = null;
            }

            return static::row([$o->number, $o->product?->name, $o->qty_produced, $o->qty_scrap, $o->material_cost, $o->labor_cost, $o->overhead_cost + $o->subcontract_cost, $o->unit_cost, $std ?? '', $std ? $o->unit_cost - $std : '']);
        })->all();

        return [['judul' => 'Biaya nyata dibanding standar', 'kolom' => ['SPK', 'Produk', 'Jadi', 'Gagal', 'Bahan', 'Tenaga', 'Overhead', 'Per unit', 'Standar sekarang', 'Selisih'], 'kanan' => [false, false, true, true, true, true, true, true, true, true], 'baris' => $out]];
    }
}
