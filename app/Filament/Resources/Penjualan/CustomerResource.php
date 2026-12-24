<?php

namespace App\Filament\Resources\Penjualan;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Exceptions\BizException;
use App\Models\Partner;
use App\Services\DocumentService;
use App\Services\PortalService;
use App\Services\PriceService;
use App\Support\Perm;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends ErpResource
{
    protected static ?string $model = Partner::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $slug = 'pelanggan';

    public static ?string $module = 'penjualan';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 60;

    public static array $names = ['Pelanggan', 'Pelanggan'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->search()->help('Kosongkan untuk nomor otomatis.'),
            F::text('name', 'Nama')->req()->search(),
            F::select('kind', 'Jenis', ['perusahaan' => 'Perusahaan', 'perorangan' => 'Perorangan'])->default('perusahaan')->form(),
            F::text('group', 'Kelompok')->filter(),
            F::text('contact_person', 'Kontak')->more(),
            F::text('phone', 'Telepon')->search(),
            F::text('whatsapp', 'WhatsApp')->form(),
            F::text('email', 'Email')->search()->tune(fn ($c) => $c->email()),
            F::text('city', 'Kota')->search(),
            F::area('address', 'Alamat'),
            F::num('lat', 'Lintang')->form()->help('Titik peta untuk rute kirim. Klik kanan lokasinya di Google Maps untuk menyalin angkanya.'),
            F::num('lng', 'Bujur')->form(),
            F::text('npwp', 'NPWP (16 digit)')->form()->section('Pajak dan syarat'),
            F::text('nik', 'NIK')->form()->section('Pajak dan syarat'),
            F::num('term_days', 'Tempo (hari)')->default(0)->section('Pajak dan syarat'),
            F::money('credit_limit', 'Limit kredit')->default(0)->section('Pajak dan syarat')->help('0 berarti tanpa batas.'),
            F::rel('price_list_id', 'Daftar harga', 'priceList')->section('Pajak dan syarat')->more(),
            F::rel('salesperson_id', 'Sales', 'salesperson')->section('Pajak dan syarat')->more(),
            F::select('currency', 'Mata uang', [])->opts(fn () => PriceService::currencyOptions())->default('IDR')->form()->section('Pajak dan syarat'),
            F::num('points', 'Poin')->list(),
            F::bool('is_vendor', 'Juga pemasok')->form()->section('Status'),
            F::bool('is_blocked', 'Daftar hitam')->filter()->section('Status'),
            F::text('block_reason', 'Alasan diblokir')->form()->section('Status'),
            F::area('notes', 'Catatan')->section('Status'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_customer', true);
    }

    public static function creating(array $data): array
    {
        return ['is_customer' => true] + $data;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone', 'email'];
    }

    public static function rowActions(): array
    {
        return [static::group([
            Act::make('portal', 'Tautan portal', 'heroicon-m-link', fn (Partner $record) => PortalService::notifyLink($record))->visible(fn () => Perm::can('penjualan', 'proses')),
            Act::make('portal_baru', 'Ganti tautan portal', 'heroicon-m-arrow-path', function (Partner $record) {
                $record->update(['portal_token' => bin2hex(random_bytes(20))]);
            }, 'Tautan lama tidak berlaku lagi.', 'gray', [], 'Tautan portal yang lama tidak bisa dipakai lagi.')->visible(fn () => Perm::can('penjualan', 'proses')),
            Act::make('poin', 'Tukar poin', 'heroicon-m-gift', function (Partner $record, array $data) {
                if ($data['poin'] > $record->points) {
                    throw new BizException('Poin tidak cukup.');
                }
                DocumentService::points($record, -(int) $data['poin'], null, $data['ket']);
            }, 'Poin ditukar.', 'gray', [TextInput::make('poin')->label('Jumlah poin')->integer()->minValue(1)->required(), TextInput::make('ket')->label('Ditukar dengan')->required()])->visible(fn (Partner $record) => $record->points > 0 && Perm::can('penjualan', 'proses')),
        ])];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomer::route('/'),
            'create' => Pages\CreateCustomer::route('/baru'),
            'view' => Pages\ViewCustomer::route('/{record}'),
            'edit' => Pages\EditCustomer::route('/{record}/ubah'),
        ];
    }
}
