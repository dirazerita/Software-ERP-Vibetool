<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\CustomField;
use Filament\Schemas\Components\Utilities\Get;

class CustomFieldResource extends ErpResource
{
    protected static ?string $model = CustomField::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-plus';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Alur kerja';

    public static int $order = 42;

    public static array $names = ['Kolom kustom', 'Kolom kustom'];

    public static function fields(): array
    {
        return [
            F::select('entity', 'Di layar', ['partners' => 'Pelanggan & pemasok', 'products' => 'Produk', 'documents' => 'Dokumen jual/beli', 'leads' => 'Prospek', 'employees' => 'Karyawan', 'projects' => 'Proyek', 'tickets' => 'Tiket', 'service_orders' => 'Servis', 'contracts' => 'Kontrak', 'assets' => 'Aset', 'payments' => 'Pembayaran', 'production_orders' => 'Perintah produksi'])->req()->filter(),
            F::text('label', 'Nama kolom')->req()->search(),
            F::text('key', 'Kunci')->req()->help('Huruf kecil tanpa spasi, contoh nomor_kontainer.')->tune(fn ($c) => $c->regex('/^[a-z][a-z0-9_]*$/')->maxLength(40)),
            F::select('type', 'Jenis', ['teks' => 'Teks', 'angka' => 'Angka', 'tanggal' => 'Tanggal', 'pilihan' => 'Pilihan', 'ya_tidak' => 'Ya/tidak'])->req()->default('teks')->tune(fn ($c) => $c->live()),
            F::tags('options', 'Isi pilihan')->form()->tune(fn ($c) => $c->visible(fn (Get $get) => $get('type') === 'pilihan')),
            F::bool('required', 'Wajib diisi'),
            F::bool('show_in_table', 'Tampil di daftar')->default(true),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCustomField::route('/'),
        ];
    }
}
