<?php

namespace App\Filament\Resources\Persediaan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Lot;
use App\Models\StockMove;
use App\Services\StockService;
use Filament\Actions\Action;

class LotResource extends ErpResource
{
    protected static ?string $model = Lot::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-finger-print';

    public static ?string $module = 'persediaan';

    public static ?string $cluster_ = 'Produk';

    public static int $order = 13;

    public static array $names = ['Lot/nomor seri', 'Lot & nomor seri'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search(),
            F::rel('product_id', 'Produk', 'product')->filter()->search(),
            F::select('kind', 'Jenis', ['lot' => 'Lot', 'seri' => 'Nomor seri'])->filter(),
            F::num('sisa', 'Sisa stok')->column(fn ($c) => $c->state(fn (Lot $record) => StockService::onHand($record->product_id, null, null, $record->id))->sortable(false)),
            F::date('expired_at', 'Kedaluwarsa')->filter()->column(fn ($c) => $c->color(fn (Lot $record) => $record->expired_at && $record->expired_at < now()->addDays(30) ? 'danger' : null)),
            F::datetime('created_at', 'Dicatat'),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('jejak')->label('Jejak')->icon('heroicon-m-map')->modalHeading(fn (Lot $record) => 'Jejak '.$record->number)->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
            ->modalContent(fn (Lot $record) => view('erp.jejak-lot', ['moves' => StockMove::with('warehouse', 'source')->where('lot_id', $record->id)->orderBy('id')->get()]))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLot::route('/'),
        ];
    }
}
