<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\BillingReceipt;
use Filament\Actions\Action;
use Filament\Schemas\Components\Utilities\Get;

class BillingReceiptResource extends ErpResource
{
    protected static ?string $model = BillingReceipt::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 41;

    public static array $names = ['Tukar faktur', 'Tukar faktur'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('partner_id', 'Pelanggan', 'partner', 'name', fn ($q) => $q->where('is_customer', true))->req()->filter()->tune(fn ($c) => $c->live()),
            F::select('document_ids', 'Faktur yang ditagih', [])->form()->full()->tune(fn ($c) => $c->multiple()->native(false)->required()->options(fn (Get $get) => Pick::openInvoices($get('partner_id')))),
            F::date('collect_date', 'Janji bayar'),
            F::money('total', 'Total')->list()->total(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('cetak')->label('Cetak')->icon('heroicon-m-printer')->url(fn (BillingReceipt $record) => route('cetak.tanda-terima', $record))->openUrlInNewTab()];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBillingReceipt::route('/'),
        ];
    }
}
