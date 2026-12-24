<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\AccountingBook;
use App\Services\BookService;
use App\Support\Perm;
use Filament\Forms\Components\TextInput;

class AccountingBookResource extends ErpResource
{
    protected static ?string $model = AccountingBook::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Standar akuntansi';

    public static int $order = 60;

    public static array $names = ['Buku standar', 'Buku standar'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::select('standard', 'Standar', BookService::STANDARDS)->req(),
            F::bool('use_leases', 'Hitung sewa sebagai aset hak guna')->help('PSAK 116 dan IFRS 16. Sewanya didaftarkan di Sewa jangka panjang.'),
            F::text('synced_to', 'Dihitung sampai')->list(),
            F::bool('is_active', 'Aktif')->default(true),
            F::json('asset_rules', 'Cara menyusutkan aset', [F::text('kategori', 'Kategori aset')->help('Kosongkan untuk semua yang lain.'), F::select('metode', 'Metode', ['garis_lurus' => 'Garis lurus', 'saldo_menurun' => 'Saldo menurun'])->req(), F::num('bulan', 'Umur (bulan)')->req(), F::num('residu', 'Nilai sisa (%)')->default(0)])->help('Tanpa aturan, penyusutannya sama dengan buku utama. Buku fiskal memakai kelompok harta di tiap aset.'),
            F::json('ecl', 'Cadangan piutang tak tertagih', [F::select('umur', 'Umur piutang', ['belum' => 'Belum jatuh tempo', 'h30' => 'Lewat 1-30 hari', 'h60' => 'Lewat 31-60 hari', 'h90' => 'Lewat 61-90 hari', 'lebih' => 'Lewat lebih dari 90 hari'])->req(), F::pct('persen', 'Kerugian')->req()]),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function headerActions(): array
    {
        return [Act::make('standar', 'Pakai susunan umum', 'heroicon-m-sparkles', fn () => BookService::defaults().' buku ditambahkan.', null, 'primary', [], 'Membuat buku PSAK/IFRS, SAK EP, SAK EMKM, dan Fiskal. Buku utama Anda tidak berubah.')->visible(fn () => Perm::can('akuntansi', 'buat') && AccountingBook::doesntExist())];
    }

    public static function viewActions(): array
    {
        return [
            Act::make('hitung', 'Hitung sampai bulan', 'heroicon-m-calculator', fn (AccountingBook $record, array $data) => BookService::sync($record, $data['bulan']).' jurnal penyesuaian dibuat.', null, 'primary', [TextInput::make('bulan')->label('Bulan')->type('month')->default(now()->subMonthNoOverflow()->format('Y-m'))->required()])->visible(fn () => Perm::can('akuntansi', 'proses')),
            Act::make('ulang', 'Hitung dari awal', 'heroicon-m-arrow-path', fn (AccountingBook $record) => BookService::rebuild($record).' jurnal penyesuaian dibuat.', null, 'gray', [], 'Penyesuaian otomatis di buku ini dihapus lalu dihitung lagi dengan aturan sekarang. Penyesuaian yang Anda tulis sendiri dan buku utama tidak berubah.')->visible(fn (AccountingBook $record) => $record->synced_to && Perm::can('akuntansi', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAccountingBook::route('/'),
            'create' => Pages\CreateAccountingBook::route('/baru'),
            'view' => Pages\ViewAccountingBook::route('/{record}'),
            'edit' => Pages\EditAccountingBook::route('/{record}/ubah'),
        ];
    }
}
