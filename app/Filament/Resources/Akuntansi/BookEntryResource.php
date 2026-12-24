<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\BookEntry;
use App\Services\BookService;
use Illuminate\Database\Eloquent\Model;

class BookEntryResource extends ErpResource
{
    protected static ?string $model = BookEntry::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Standar akuntansi';

    public static int $order = 61;

    public static array $names = ['Penyesuaian buku', 'Penyesuaian buku'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search()->list(),
            F::rel('accounting_book_id', 'Buku', 'accountingBook')->req()->filter(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::select('kind', 'Jenis', BookService::KINDS)->list()->filter(),
            F::text('description', 'Keterangan')->req()->search(),
            F::lines('lines', 'Akun', [F::rel('account_id', 'Akun', 'account', 'name', fn ($q) => $q->where('is_group', false))->req(), F::money('debit', 'Debit')->default(0), F::money('credit', 'Kredit')->default(0)]),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->kind !== 'manual';
    }

    public static function saved(Model $record): void
    {
        BookService::assertBalanced($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBookEntry::route('/'),
            'create' => Pages\CreateBookEntry::route('/baru'),
            'view' => Pages\ViewBookEntry::route('/{record}'),
            'edit' => Pages\EditBookEntry::route('/{record}/ubah'),
        ];
    }
}
