<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Actions\RevenueActions;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\RevenueContract;
use App\Services\RevenueService;
use Illuminate\Database\Eloquent\Model;

class RevenueContractResource extends ErpResource
{
    protected static ?string $model = RevenueContract::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-currency-dollar';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pendapatan kontrak';

    public static int $order = 50;

    public static array $names = ['Kontrak pendapatan', 'Kontrak pendapatan'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search()->list(),
            F::text('name', 'Nama kontrak')->req()->search(),
            F::rel('partner_id', 'Pelanggan', 'partner')->req()->filter()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now()),
            F::money('price', 'Harga kontrak')->req()->help('Sebelum PPN.'),
            F::money('variable_price', 'Perkiraan bonus atau potongan')->default(0)->help('Isi minus untuk potongan. Hanya yang hampir pasti terjadi.')->more(),
            F::rel('document_id', 'Pesanan penjualan', 'document', 'number', fn ($q) => $q->where('type', 'pesanan_jual'))->help('Faktur dari pesanan ini otomatis masuk ke kontrak.')->more(),
            F::money('billed', 'Sudah ditagih')->list(),
            F::money('recognized', 'Sudah diakui')->list(),
            F::status(['draft' => 'Draf', 'aktif' => 'Aktif', 'selesai' => 'Selesai', 'batal' => 'Batal']),
            F::lines('obligations', 'Yang dijanjikan ke pelanggan', [F::text('name', 'Barang atau jasa')->req(), F::money('standalone_price', 'Harga bila dijual sendiri')->req(), F::select('method', 'Diakui', RevenueService::METHODS)->req()->default('sekaligus'), F::date('starts_at', 'Mulai'), F::date('ends_at', 'Selesai'), F::rel('account_id', 'Akun pendapatan', 'account', 'name', fn ($q) => $q->where('type', 'pendapatan')->where('is_group', false))]),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function viewActions(): array
    {
        return RevenueActions::all();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRevenueContract::route('/'),
            'create' => Pages\CreateRevenueContract::route('/baru'),
            'view' => Pages\ViewRevenueContract::route('/{record}'),
            'edit' => Pages\EditRevenueContract::route('/{record}/ubah'),
        ];
    }
}
