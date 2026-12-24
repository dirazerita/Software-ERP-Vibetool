<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Exceptions\BizException;
use App\Models\Bom;
use App\Services\ProductionService;
use Filament\Schemas\Components\Utilities\Get;

class BomResource extends ErpResource
{
    protected static ?string $model = Bom::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-puzzle-piece';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Rancangan';

    public static int $order = 10;

    public static array $names = ['BOM', 'Bill of materials'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->list()->search(),
            F::rel('product_id', 'Produk jadi', 'product', 'name', fn ($q) => $q->where('type', 'stok'))->req()->filter()->search(),
            F::num('version', 'Versi')->list(),
            F::num('qty', 'Hasil per resep')->req()->default(1),
            F::select('kind', 'Jenis', ['produksi' => 'Produksi sendiri', 'subkontrak' => 'Makloon/subkontrak'])->default('produksi')->filter()->tune(fn ($c) => $c->live()),
            F::rel('vendor_id', 'Mitra makloon', 'vendor', 'name', fn ($q) => $q->where('is_vendor', true))->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('kind') === 'subkontrak')),
            F::money('subcontract_cost', 'Ongkos makloon per resep')->default(0)->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('kind') === 'subkontrak')),
            F::bool('is_active', 'Aktif')->default(true)->filter(),
            F::money('biaya', 'Biaya per unit')->list()->column(fn ($c) => $c->state(function (Bom $record) {
                try {
                    return ProductionService::cost($record)['per_unit'];
                } catch (BizException) {
                    return null;
                }
            })->sortable(false)),
            F::area('notes', 'Catatan'),
            F::lines('lines', 'Bahan', [
                F::rel('product_id', 'Bahan', 'product')->req(),
                F::num('qty', 'Jumlah')->req()->span(130),
                F::pct('scrap_pct', 'Susut %')->default(0)->span(110),
                F::text('notes', 'Catatan'),
            ])->req(),
            F::lines('operations', 'Langkah kerja (routing)', [
                F::num('sequence', 'Urut')->default(1)->span(80),
                F::text('name', 'Langkah')->req(),
                F::rel('work_center_id', 'Pusat kerja', 'workCenter')->req(),
                F::num('setup_minutes', 'Persiapan (menit)')->default(0)->span(130),
                F::num('minutes', 'Kerja per resep (menit)')->default(0)->span(130),
            ]),
            F::lines('outputs', 'Produk samping', [
                F::rel('product_id', 'Produk', 'product')->req(),
                F::num('qty', 'Jumlah')->req()->span(130),
                F::pct('cost_share', 'Bagian biaya %')->default(0)->span(130),
            ]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBom::route('/'),
            'create' => Pages\CreateBom::route('/baru'),
            'view' => Pages\ViewBom::route('/{record}'),
            'edit' => Pages\EditBom::route('/{record}/ubah'),
        ];
    }
}
