<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Filament\Pages\Akuntansi\BukuBesar;
use App\Models\Account;
use App\Services\Ledger;
use Filament\Actions\Action;
use Filament\Tables\Table;

class AccountResource extends ErpResource
{
    protected static ?string $model = Account::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bars-3-bottom-left';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Data master';

    public static int $order = 60;

    public static array $names = ['Akun', 'Daftar akun'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->req()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::select('type', 'Tipe', Ledger::TYPES)->req()->filter(),
            F::select('subtype', 'Kelompok', Ledger::SUBTYPES)->req()->filter(),
            F::rel('parent_id', 'Induk', 'parent', 'name', fn ($q) => $q->where('is_group', true))->form(),
            F::bool('is_group', 'Akun induk')->form(),
            F::text('bank_name', 'Nama bank')->form(),
            F::text('bank_number', 'Nomor rekening')->form(),
            F::select('tax_rule', 'Perlakuan pajak', ['tidak_diakui' => 'Tidak diakui pajak (koreksi penuh)', 'setengah' => 'Diakui separuh', 'final' => 'Sudah kena PPh final'])->form()->help('Untuk akun pendapatan dan beban. Dipakai di Rekonsiliasi fiskal.'),
            F::money('saldo', 'Saldo')->list()->column(fn ($c) => $c->state(fn (Account $record) => $record->is_group ? null : Ledger::balance($record->id) * (in_array($record->type, ['aset', 'beban'], true) ? 1 : -1))->sortable(false)),
            F::bool('is_active', 'Aktif')->default(true)->filter(),
        ];
    }

    public static function tableQuery(Table $table): Table
    {
        return $table->defaultSort('code')->paginationPageOptions([50, 100, 200])->defaultPaginationPageOption(100);
    }

    public static function rowActions(): array
    {
        return [Action::make('buku')->label('Buku besar')->icon('heroicon-m-book-open')->visible(fn (Account $record) => ! $record->is_group)->url(fn (Account $record) => BukuBesar::getUrl(['akun' => $record->id]))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAccount::route('/'),
        ];
    }
}
