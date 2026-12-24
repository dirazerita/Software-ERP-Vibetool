<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\MarketplaceShop;
use App\Services\MarketplaceSync;
use App\Support\Perm;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class MarketplaceShopResource extends ErpResource
{
    protected static ?string $model = MarketplaceShop::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Marketplace';

    public static int $order = 43;

    public static array $names = ['Toko marketplace', 'Toko marketplace'];

    public static function fields(): array
    {
        return [
            F::select('platform', 'Marketplace', MarketplaceSync::NAMES)->list()->filter(),
            F::text('name', 'Nama toko')->req()->search(),
            F::rel('warehouse_id', 'Gudang', 'warehouse')->help('Pesanan mengurangi stok gudang ini, dan stok yang dikirim dihitung dari sini. Kosongkan untuk semua gudang.'),
            F::bool('pull_orders', 'Tarik pesanan')->default(true),
            F::bool('post_orders', 'Langsung konfirmasi pesanan')->form(),
            F::bool('push_stock', 'Kirim stok')->help('Stok di marketplace akan ditimpa dengan stok siap jual di sini.'),
            F::bool('pull_chats', 'Tarik obrolan pembeli')->form()->help('Tokopedia & Shop dan Lazada. Memerlukan izin obrolan dari marketplace.'),
            F::select('status', 'Status', ['aktif' => 'Aktif', 'jeda' => 'Dijeda', 'izin habis' => 'Izin habis'])->filter(),
            F::datetime('orders_synced_at', 'Pesanan terakhir ditarik')->list(),
            F::datetime('refresh_expires_at', 'Izin berlaku sampai')->list()->more(),
            F::text('last_error', 'Masalah')->list()->column(fn ($c) => $c->color('danger')->wrap()),
        ];
    }

    /** Toko hanya ditambah lewat izin resmi marketplace, bukan diketik. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return Perm::can('penjualan', 'hapus') && Perm::can('pengaturan', 'ubah');
    }

    public static function headerActions(): array
    {
        return [Act::make('hubungkan', 'Hubungkan toko', 'heroicon-m-link', fn (array $data) => redirect()->away(MarketplaceSync::connectUrl($data['platform'])), null, 'primary', [
            Select::make('platform')->label('Marketplace')->options(array_diff_key(MarketplaceSync::NAMES, ['blibli' => 1]))->required()->helperText('Anda akan dibawa ke halaman marketplace untuk memberi izin.'),
        ])->visible(fn () => Perm::can('pengaturan', 'ubah')),
            Act::make('blibli', 'Hubungkan Blibli', 'heroicon-m-link', fn (array $data) => 'Toko '.MarketplaceSync::connectBlibli($data['nama'], $data['kode'], $data['pengguna'], $data['kunci'])->name.' tersambung.', null, 'gray', [
                TextInput::make('nama')->label('Nama toko')->required()->maxLength(100),
                TextInput::make('kode')->label('Kode toko (Merchant Code)')->required()->maxLength(60),
                TextInput::make('pengguna')->label('Email akun Seller Center')->required()->maxLength(120),
                TextInput::make('kunci')->label('API Seller Key')->password()->required()->autocomplete('new-password')->maxLength(200)->helperText('Dari Seller Center > Profil > Seller API Manager.'),
            ])->visible(fn () => Perm::can('pengaturan', 'ubah')),
        ];
    }

    public static function rowActions(): array
    {
        $go = fn (MarketplaceShop $record) => $record->status === 'aktif' && Perm::can('penjualan', 'proses');

        return [static::group([
            Act::make('tarik', 'Tarik pesanan sekarang', 'heroicon-m-arrow-down-tray', function (MarketplaceShop $record) {
                $r = MarketplaceSync::pullOrders($record);

                return "{$r['masuk']} pesanan masuk, {$r['batal']} dibatalkan, ".count($r['gagal']).' gagal.';
            })->visible($go),
            Act::make('barang', 'Cocokkan barang', 'heroicon-m-arrows-right-left', function (MarketplaceShop $record) {
                $r = MarketplaceSync::syncItems($record);

                return "{$r['cocok']} dari {$r['barang']} barang cocok dengan produk di sini.";
            })->visible($go),
            Act::make('stok', 'Kirim stok sekarang', 'heroicon-m-arrow-up-tray', function (MarketplaceShop $record) {
                $r = MarketplaceSync::pushStock($record);

                return "Stok {$r['terkirim']} barang dikirim, {$r['gagal']} gagal.";
            }, null, 'gray', [], 'Stok di marketplace akan ditimpa dengan stok siap jual di sini.')->visible($go),
        ])];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMarketplaceShop::route('/')];
    }
}
