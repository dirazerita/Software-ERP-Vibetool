<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\QualityPlan;

class QualityPlanResource extends ErpResource
{
    protected static ?string $model = QualityPlan::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Mutu dan mesin';

    public static int $order = 40;

    public static array $names = ['Rencana mutu', 'Rencana mutu'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::rel('product_id', 'Produk', 'product')->help('Kosongkan untuk semua produk.'),
            F::select('stage', 'Tahap', ['masuk' => 'Barang masuk', 'proses' => 'Dalam proses', 'akhir' => 'Barang jadi'])->req()->default('masuk')->filter(),
            F::bool('is_active', 'Aktif')->default(true),
            F::json('parameters', 'Parameter', [
                F::text('nama', 'Yang diperiksa')->req(),
                F::text('standar', 'Standar'),
                F::num('min', 'Batas bawah')->span(130),
                F::num('max', 'Batas atas')->span(130),
            ]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageQualityPlan::route('/'),
        ];
    }
}
