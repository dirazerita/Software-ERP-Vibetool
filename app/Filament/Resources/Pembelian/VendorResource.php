<?php

namespace App\Filament\Resources\Pembelian;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Partner;
use App\Services\BankSnapService;
use App\Services\PriceService;
use App\Services\PurchaseService;
use App\Services\VendorPortalService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Builder;

class VendorResource extends ErpResource
{
    protected static ?string $model = Partner::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $slug = 'pemasok';

    public static ?string $module = 'pembelian';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 60;

    public static array $names = ['Pemasok', 'Pemasok'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->search()->help('Kosongkan untuk nomor otomatis.'),
            F::text('name', 'Nama')->req()->search(),
            F::text('contact_person', 'Kontak'),
            F::text('phone', 'Telepon')->search(),
            F::text('whatsapp', 'WhatsApp')->form(),
            F::text('email', 'Email')->search()->tune(fn ($c) => $c->email()),
            F::text('city', 'Kota'),
            F::area('address', 'Alamat'),
            F::text('npwp', 'NPWP (16 digit)')->form(),
            F::num('term_days', 'Tempo (hari)')->default(0),
            F::select('currency', 'Mata uang', [])->opts(fn () => PriceService::currencyOptions())->default('IDR')->form(),
            F::select('bank_code', 'Bank', BankSnapService::CODES)->form(),
            F::text('bank_number', 'Nomor rekening')->form(),
            F::text('bank_holder', 'Nama pemilik rekening')->form()->help('Dipakai saat membayar massal.'),
            F::bool('is_customer', 'Juga pelanggan')->form(),
            F::bool('is_blocked', 'Daftar hitam')->filter(),
            F::text('block_reason', 'Alasan diblokir')->form(),
            F::num('nilai', 'Nilai')->list()->column(fn ($c) => $c->state(fn (Partner $record) => PurchaseService::score($record)['nilai'])->sortable(false)),
            F::status(['menunggu' => 'Menunggu', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak'], [], 'vendor_status', 'Pendaftaran')->more(),
            F::area('vendor_profile', 'Barang atau jasa yang ditawarkan'),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function rowActions(): array
    {
        $new = fn (Partner $record) => $record->vendor_status === 'menunggu' && Perm::can('pembelian', 'proses');

        return [
            Act::make('terima', 'Terima', 'heroicon-m-check', fn (Partner $record) => VendorPortalService::decide($record, true), 'Pemasok diterima dan diberi tahu lewat email.', 'success', [], true)->visible($new),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (Partner $record) => VendorPortalService::decide($record, false), 'Pendaftaran ditolak.', 'danger', [], true)->visible($new),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_vendor', true);
    }

    public static function creating(array $data): array
    {
        return ['is_vendor' => true, 'is_customer' => (bool) ($data['is_customer'] ?? false)] + $data;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone', 'email'];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVendor::route('/'),
            'create' => Pages\CreateVendor::route('/baru'),
            'view' => Pages\ViewVendor::route('/{record}'),
            'edit' => Pages\EditVendor::route('/{record}/ubah'),
        ];
    }
}
