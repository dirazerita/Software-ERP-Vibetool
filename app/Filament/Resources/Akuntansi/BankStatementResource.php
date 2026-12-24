<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Models\BankStatement;
use App\Models\JournalLine;
use App\Services\AccountingService;
use App\Support\Perm;
use App\Support\Rp;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BankStatementResource extends ErpResource
{
    protected static ?string $model = BankStatement::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pencatatan';

    public static int $order = 23;

    public static array $names = ['Mutasi bank', 'Rekonsiliasi bank'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::date('date', 'Tanggal')->filter(),
            F::rel('account_id', 'Rekening', 'account')->filter(),
            F::text('description', 'Keterangan')->search(),
            F::money('amount', 'Jumlah')->column(fn ($c) => $c->color(fn ($state) => $state < 0 ? 'danger' : 'success')),
            F::status(['belum' => 'Belum cocok', 'cocok' => 'Cocok'], ['belum' => 'warning']),
            F::text('journal', 'Jurnal')->column(fn ($c) => $c->state(fn (BankStatement $record) => $record->journalLine?->journal?->number)),
        ];
    }

    public static function headerActions(): array
    {
        return [
            Act::make('impor_mutasi', 'Impor mutasi', 'heroicon-m-arrow-up-tray', function (array $data) {
                $r = AccountingService::importStatement((int) $data['account_id'], Storage::disk('local')->path($data['berkas']));
                Storage::disk('local')->delete($data['berkas']);

                return "{$r['baru']} baris baru, {$r['cocok']} langsung cocok, {$r['ganda']} dilewati karena sudah ada.";
            }, null, 'primary', [Pick::cash('account_id', 'Rekening'), FileUpload::make('berkas')->label('Berkas mutasi (CSV atau MT940)')->disk('local')->directory('impor')->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/octet-stream'])->required()->helperText('Kolom CSV: tanggal, keterangan, debit dan kredit (atau jumlah), saldo.')])->visible(fn () => Perm::can('akuntansi', 'proses')),
            Act::make('cocokkan', 'Cocokkan otomatis', 'heroicon-m-sparkles', fn (array $data) => AccountingService::autoMatch((int) $data['account_id']).' baris dicocokkan.', null, 'gray', [Pick::cash('account_id', 'Rekening')])->visible(fn () => Perm::can('akuntansi', 'proses')),
        ];
    }

    public static function rowActions(): array
    {
        $open = fn (BankStatement $record) => $record->status === 'belum' && Perm::can('akuntansi', 'proses');

        return [
            Act::make('pilih', 'Pilih jurnal', 'heroicon-m-link', fn (BankStatement $record, array $data) => AccountingService::match($record, JournalLine::findOrFail($data['baris'])), 'Mutasi dicocokkan.', 'primary', [
                Select::make('baris')->label('Transaksi di buku')->required()->options(fn (?BankStatement $record) => $record ? JournalLine::with('journal')->where('account_id', $record->account_id)->whereNull('bank_statement_id')->where($record->amount > 0 ? 'debit' : 'credit', '>', 0)->latest('date')->limit(100)->get()
                    ->mapWithKeys(fn ($l) => [$l->id => $l->date->format('d/m/Y').' · '.Rp::f($l->debit - $l->credit).' · '.$l->journal->number.' '.Str::limit((string) $l->description, 40)]) : [])->searchable(),
            ])->visible($open),
            Act::make('catat', 'Catat langsung', 'heroicon-m-plus', fn (BankStatement $record, array $data) => AccountingService::journalFromStatement($record, (int) $data['akun']), 'Jurnal dibuat dan dicocokkan.', 'gray', [Pick::accounts('akun', 'Akun lawan')->required()])->visible($open),
            Act::make('lepas', 'Lepas', 'heroicon-m-x-mark', fn (BankStatement $record) => AccountingService::unmatch($record), 'Pencocokan dilepas.')->visible(fn (BankStatement $record) => $record->status === 'cocok' && Perm::can('akuntansi', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageBankStatement::route('/'),
        ];
    }
}
