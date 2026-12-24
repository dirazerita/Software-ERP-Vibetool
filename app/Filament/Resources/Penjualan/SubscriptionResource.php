<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Subscription;
use App\Services\AccountingService;
use App\Support\Perm;

class SubscriptionResource extends ErpResource
{
    protected static ?string $model = Subscription::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Transaksi';

    public static int $order = 40;

    public static array $names = ['Langganan', 'Langganan'];

    public static function fields(): array
    {
        return [
            F::text('name', 'Nama')->req()->search(),
            F::rel('partner_id', 'Pelanggan', 'partner', 'name', fn ($q) => $q->where('is_customer', true))->req()->filter(),
            F::num('interval_months', 'Setiap (bulan)')->req()->default(1),
            F::date('next_date', 'Tagihan berikutnya')->req()->default(fn () => now()->addMonth()->startOfMonth()),
            F::date('end_date', 'Berakhir'),
            F::bool('auto_post', 'Langsung posting')->default(true)->form(),
            F::select('status', 'Status', ['aktif' => 'Aktif', 'jeda' => 'Dijeda', 'berakhir' => 'Berakhir'])->default('aktif')->filter(),
            F::num('run_count', 'Sudah ditagih')->list(),
            F::lines('lines', 'Isi langganan', [
                F::rel('product_id', 'Produk/jasa', 'product'),
                F::text('description', 'Keterangan'),
                F::num('qty', 'Jumlah')->default(1)->req()->span(100),
                F::money('price', 'Harga')->req()->span(170),
                F::rel('tax_id', 'Pajak', 'tax', 'code')->span(130),
            ]),
        ];
    }

    public static function headerActions(): array
    {
        return [Act::make('jalankan', 'Terbitkan tagihan', 'heroicon-m-play', fn () => AccountingService::runRecurring().' tagihan/transaksi berulang diterbitkan.')->visible(fn () => Perm::can('penjualan', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscription::route('/'),
            'create' => Pages\CreateSubscription::route('/baru'),
            'edit' => Pages\EditSubscription::route('/{record}/ubah'),
        ];
    }
}
