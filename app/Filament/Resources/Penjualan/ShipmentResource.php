<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Shipment;
use App\Services\CourierService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class ShipmentResource extends ErpResource
{
    protected static ?string $model = Shipment::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paper-airplane';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Pengiriman';

    public static int $order = 40;

    public static array $names = ['Kiriman', 'Kiriman kurir'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::rel('document_id', 'Surat jalan', 'document', 'number', fn ($q) => $q->whereIn('type', ['pengiriman', 'pesanan_jual', 'faktur_jual'])->latest('id')),
            F::text('recipient', 'Penerima')->req()->search(),
            F::text('phone', 'Telepon')->form(),
            F::text('city', 'Kota tujuan'),
            F::text('destination_label', 'Kecamatan dan kota')->form()->help('Untuk tarif Biteship atau RajaOngkir. Kosongkan untuk memakai kota tujuan.'),
            F::area('address', 'Alamat'),
            F::num('weight', 'Berat (kg)')->req()->default(1),
            F::num('length', 'Panjang (cm)')->form(),
            F::num('width', 'Lebar (cm)')->form(),
            F::num('height', 'Tinggi (cm)')->form(),
            F::text('courier_name', 'Kurir')->filter(),
            F::text('service', 'Layanan'),
            F::text('tracking_no', 'No. resi')->search(),
            F::money('cost', 'Ongkos')->total(),
            F::status(CourierService::STATUS),
            F::datetime('checked_at', 'Terakhir dilacak')->more(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function saving(array $data): array
    {
        return CourierService::tidy($data);
    }

    public static function viewActions(): array
    {
        $can = fn () => Perm::can('penjualan', 'ubah');

        return [
            Act::make('banding', 'Bandingkan tarif', 'heroicon-m-scale', fn (Shipment $record, array $data) => CourierService::choose($record, (string) $data['tarif']), 'Kurir dipilih.', 'primary', [Select::make('tarif')->label('Pilih kurir')->required()->options(fn (?Shipment $record) => $record ? CourierService::options($record) : [])->helperText('Urut dari yang termurah.')])->visible(fn (Shipment $record) => $can() && in_array($record->status, ['draft', 'siap'], true)),
            Act::make('kirim', 'Isi resi', 'heroicon-m-paper-airplane', fn (Shipment $record, array $data) => CourierService::send($record, (string) $data['resi']), 'Resi disimpan.', 'success', [TextInput::make('resi')->label('No. resi')->required()->maxLength(60)])->visible(fn (Shipment $record) => $can() && in_array($record->status, ['draft', 'siap'], true)),
            Act::make('lacak', 'Lacak sekarang', 'heroicon-m-map-pin', fn (Shipment $record) => CourierService::track($record), null, 'info')->visible(fn (Shipment $record) => $can() && filled($record->tracking_no) && ! in_array($record->status, ['terkirim', 'batal'], true)),
            Act::make('sampai', 'Tandai sampai', 'heroicon-m-check-badge', fn (Shipment $record) => CourierService::mark($record, 'terkirim', 'Ditandai sampai oleh '.auth()->user()->name), 'Kiriman ditandai sampai.', 'success', [], true)->visible(fn (Shipment $record) => $can() && in_array($record->status, ['dikirim', 'masalah'], true)),
            Action::make('label')->label('Cetak label')->icon('heroicon-m-printer')->color('gray')->url(fn (Shipment $record) => route('cetak.kiriman', $record))->openUrlInNewTab(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListShipment::route('/'),
            'create' => Pages\CreateShipment::route('/baru'),
            'view' => Pages\ViewShipment::route('/{record}'),
            'edit' => Pages\EditShipment::route('/{record}/ubah'),
        ];
    }
}
