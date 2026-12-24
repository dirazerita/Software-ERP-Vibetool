<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\LandedCost;
use App\Services\AccountingService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class LandedCostResource extends ErpResource
{
    protected static ?string $model = LandedCost::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-asia-australia';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 45;

    public static array $names = ['Biaya masuk', 'Biaya masuk (landed cost)'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::date('date', 'Tanggal')->req()->default(fn () => now()),
            F::rel('receipt_id', 'Penerimaan barang', 'receipt', 'number', fn ($q) => $q->where('type', 'penerimaan')->where('status', 'selesai')->latest('id'))->req(),
            F::text('description', 'Jenis biaya')->req()->help('Contoh: bea masuk, ongkos kapal, asuransi.'),
            F::money('amount', 'Jumlah')->req()->total(),
            F::select('method', 'Dibagi menurut', ['nilai' => 'Nilai barang', 'jumlah' => 'Jumlah barang', 'berat' => 'Berat'])->req()->default('nilai'),
            F::rel('partner_id', 'Dibayar ke', 'partner')->form(),
            F::rel('account_id', 'Akun lawan', 'account')->form()->help('Kosongkan untuk hutang usaha.'),
            F::status(['draft' => 'Draf', 'selesai' => 'Diposting']),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function rowActions(): array
    {
        return [Act::make('posting', 'Posting', 'heroicon-m-check', fn (LandedCost $record) => AccountingService::postLandedCost($record), 'Biaya masuk dibagi ke harga pokok barang.', 'success', [], true)
            ->visible(fn (LandedCost $record) => $record->status === 'draft' && Perm::can('pembelian', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageLandedCost::route('/'),
        ];
    }
}
