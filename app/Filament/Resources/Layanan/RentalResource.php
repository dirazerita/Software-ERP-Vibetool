<?php

namespace App\Filament\Resources\Layanan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\Rental;
use App\Services\ProjectService;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class RentalResource extends ErpResource
{
    protected static ?string $model = Rental::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    public static ?string $module = 'layanan';

    public static ?string $cluster_ = 'Servis dan sewa';

    public static int $order = 21;

    public static array $names = ['Sewa', 'Penyewaan'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::rel('partner_id', 'Penyewa', 'partner')->req()->filter()->search(),
            F::date('starts_at', 'Mulai')->req()->default(fn () => now())->filter(),
            F::date('ends_at', 'Sampai')->req()->default(fn () => now()->addDay()),
            F::money('deposit', 'Deposit')->default(0),
            F::money('penalty_per_day', 'Denda per hari')->default(0)->form(),
            F::money('total', 'Total sewa')->list()->total(),
            F::date('returned_at', 'Dikembalikan')->list(),
            F::status(['draft' => 'Draf', 'berjalan' => 'Disewa', 'selesai' => 'Dikembalikan']),
            F::area('notes', 'Catatan'),
            F::lines('lines', 'Barang disewa', [
                F::rel('asset_id', 'Aset', 'asset'),
                F::text('description', 'Atau keterangan'),
                F::num('qty', 'Jumlah')->req()->default(1)->span(110),
                F::money('rate', 'Tarif per hari')->req()->span(180),
            ])->req(),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function viewActions(): array
    {
        return [
            Act::make('mulai', 'Serahkan barang', 'heroicon-m-key', fn (Rental $record, array $data) => ProjectService::startRental($record, (int) $data['account_id'])->number.' dibuat.', null, 'primary', [Pick::cash('account_id', 'Deposit masuk ke')])->visible(fn (Rental $record) => $record->status === 'draft' && Perm::can('layanan', 'proses')),
            Act::make('kembali', 'Barang kembali', 'heroicon-m-arrow-uturn-left', fn (Rental $record, array $data) => ProjectService::returnRental($record, $data['tanggal'], (float) $data['rusak'], (int) $data['account_id']), 'Pengembalian dicatat.', 'success', [
                DatePicker::make('tanggal')->label('Tanggal kembali')->default(now())->required(), TextInput::make('rusak')->label('Ganti rugi kerusakan')->numeric()->prefix('Rp')->default(0)->required(), Pick::cash('account_id', 'Deposit dikembalikan dari'),
            ])->visible(fn (Rental $record) => $record->status === 'berjalan' && Perm::can('layanan', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRental::route('/'),
            'create' => Pages\CreateRental::route('/baru'),
            'view' => Pages\ViewRental::route('/{record}'),
            'edit' => Pages\EditRental::route('/{record}/ubah'),
        ];
    }
}
