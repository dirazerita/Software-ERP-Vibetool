<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\Asset;
use App\Services\AccountingService;
use App\Services\BookService;
use App\Support\Perm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

class AssetResource extends ErpResource
{
    protected static ?string $model = Asset::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home-modern';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Aset';

    public static int $order = 41;

    public static array $names = ['Aset tetap', 'Aset tetap'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->search()->help('Kosongkan untuk nomor otomatis.'),
            F::text('name', 'Nama')->req()->search(),
            F::text('category', 'Kategori')->filter(),
            F::date('acquired_at', 'Tanggal perolehan')->req()->default(fn () => now()),
            F::money('cost', 'Harga perolehan')->req()->total(),
            F::money('salvage', 'Nilai sisa')->default(0)->form(),
            F::num('life_months', 'Umur (bulan)')->req()->default(48),
            F::select('method', 'Metode', ['garis_lurus' => 'Garis lurus', 'saldo_menurun' => 'Saldo menurun ganda'])->default('garis_lurus')->form(),
            F::select('tax_group', 'Kelompok harta pajak', BookService::taxGroups())->form()->help('Dipakai buku fiskal. Kosongkan bila sama dengan buku utama.'),
            F::money('accumulated', 'Akumulasi susut')->list()->total(),
            F::money('buku', 'Nilai buku')->list()->column(fn ($c) => $c->state(fn (Asset $record) => $record->cost - $record->accumulated)->sortable(false)),
            F::rel('account_id', 'Akun aset', 'account', 'name', fn ($q) => $q->where('subtype', 'aset_tetap'))->form(),
            F::rel('expense_account_id', 'Akun beban susut', 'expenseAccount', 'name', fn ($q) => $q->where('type', 'beban')->where('is_group', false))->form(),
            F::text('location', 'Lokasi'),
            F::rel('employee_id', 'Pemegang', 'employee')->more(),
            F::rel('branch_id', 'Cabang', 'branch')->more()->filter(),
            F::date('insured_until', 'Asuransi sampai')->more(),
            F::status(['aktif' => 'Aktif', 'habis' => 'Habis disusutkan', 'dijual' => 'Dijual', 'dihapus' => 'Dihapus']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function locked(Model $record): bool
    {
        return in_array($record->status, ['dijual', 'dihapus'], true);
    }

    public static function headerActions(): array
    {
        return [Act::make('susutkan', 'Hitung penyusutan', 'heroicon-m-calculator', fn (array $data) => AccountingService::depreciate($data['bulan']).' penyusutan diposting.', null, 'primary', [
            TextInput::make('bulan')->label('Sampai bulan (tttt-bb)')->default(now()->format('Y-m'))->regex('/^\d{4}-(0[1-9]|1[0-2])$/')->required(),
        ])->visible(fn () => Perm::can('akuntansi', 'proses'))];
    }

    public static function viewActions(): array
    {
        return [Act::make('lepas', 'Jual/hapus aset', 'heroicon-m-archive-box-x-mark', fn (Asset $record, array $data) => AccountingService::dispose($record, $data['tanggal'], (float) $data['nilai'], $data['account_id'] ?? null), 'Aset dilepas dan jurnalnya dibuat.', 'danger', [
            DatePicker::make('tanggal')->label('Tanggal')->default(now())->required(), TextInput::make('nilai')->label('Hasil penjualan')->numeric()->prefix('Rp')->default(0)->required()->helperText('0 bila dihapus tanpa hasil.'), Pick::cash(),
        ])->visible(fn (Asset $record) => in_array($record->status, ['aktif', 'habis'], true) && Perm::can('akuntansi', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAsset::route('/'),
            'create' => Pages\CreateAsset::route('/baru'),
            'view' => Pages\ViewAsset::route('/{record}'),
            'edit' => Pages\EditAsset::route('/{record}/ubah'),
        ];
    }
}
