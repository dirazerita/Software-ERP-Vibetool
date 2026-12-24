<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\Act;
use App\Erp\DocumentResource;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\VendorInvoice;
use App\Services\VendorPortalService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;

class VendorInvoiceResource extends ErpResource
{
    protected static ?string $model = VendorInvoice::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 45;

    public static array $names = ['Faktur dari portal', 'Faktur dari portal'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor faktur')->search(),
            F::date('date', 'Tanggal')->filter(),
            F::rel('partner_id', 'Pemasok', 'partner')->filter(),
            F::rel('order_id', 'Pesanan', 'order', 'number'),
            F::money('amount', 'Jumlah'),
            F::text('tax_number', 'Faktur pajak')->more(),
            F::status(['menunggu' => 'Menunggu', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak']),
            F::text('reason', 'Alasan')->more(),
        ];
    }

    public static function rowActions(): array
    {
        $new = fn (VendorInvoice $record) => $record->status === 'menunggu' && Perm::can('pembelian', 'proses');

        return [
            Action::make('berkas')->label('Buka berkas')->icon('heroicon-m-document')->url(fn (VendorInvoice $record) => route('berkas.faktur-pemasok', $record->id))->openUrlInNewTab(),
            Action::make('faktur')->label('Lihat faktur')->icon('heroicon-m-arrow-top-right-on-square')->url(fn (VendorInvoice $record) => $record->document ? DocumentResource::link($record->document) : null)->visible(fn (VendorInvoice $record) => (bool) $record->document),
            Act::make('jadikan', 'Jadikan faktur pembelian', 'heroicon-m-check', fn (VendorInvoice $record) => redirect(DocumentResource::link(VendorPortalService::accept($record))), null, 'primary', [], 'Draf faktur dibuat dari pesanannya, belum diposting.')->visible($new),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (VendorInvoice $record, array $data) => VendorPortalService::reject($record, $data['alasan']), 'Pemasok diberi tahu.', 'danger', [TextInput::make('alasan')->label('Alasan')->required()->maxLength(200)])->visible($new),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageVendorInvoice::route('/')];
    }
}
