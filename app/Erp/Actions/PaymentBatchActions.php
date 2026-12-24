<?php

namespace App\Erp\Actions;

use App\Erp\Act;
use App\Erp\Exporter;
use App\Filament\Resources\Akuntansi\PaymentBatchResource;
use App\Models\Account;
use App\Models\PaymentBatch;
use App\Models\PayrollRun;
use App\Services\BankSnapService;
use App\Services\PaymentBatchService;
use App\Support\Perm;
use App\Support\Rp;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Support\Str;

/** Tombol di rincian pembayaran massal. */
class PaymentBatchActions
{
    /** @return Action[] */
    public static function all(): array
    {
        $is = fn (string ...$s) => fn (PaymentBatch $record) => in_array($record->status, $s, true) && Perm::can('akuntansi', 'buat');
        $run = fn (string ...$s) => fn (PaymentBatch $record) => in_array($record->status, $s, true) && Perm::can('akuntansi', 'proses');
        $has = fn (PaymentBatch $b, string ...$s) => $b->items()->whereIn('status', $s)->exists();
        $items = fn (?PaymentBatch $record) => $record?->items->mapWithKeys(fn ($i) => [$i->id => $i->name.', '.Rp::f($i->amount)])->all() ?? [];
        $bank = fn () => [
            Select::make('bank_code')->label('Bank')->options(BankSnapService::CODES)->searchable()->required(),
            TextInput::make('bank_number')->label('Nomor rekening')->required()->maxLength(34)->regex('/^[0-9 .\-]+$/'),
            TextInput::make('bank_holder')->label('Nama pemilik rekening')->required()->maxLength(100),
        ];

        return [
            Act::make('tagihan', 'Tambah tagihan', 'heroicon-m-document-plus', fn (PaymentBatch $record, array $data) => PaymentBatchService::addBills($record, $data['pilih'] ?? []).' tagihan ditambahkan.', null, 'primary', [
                CheckboxList::make('pilih')->label('Tagihan pemasok yang belum lunas')->bulkToggleable()->searchable()->options(fn () => PaymentBatchService::bills()->mapWithKeys(fn ($d) => [$d->id => $d->partner?->name.', '.$d->number.', '.Rp::f($d->total - $d->paid).($d->due_date ? ', tempo '.$d->due_date->format('d/m/Y') : '')])->all())->required(),
            ])->visible($is('draft')),
            Act::make('gaji', 'Tambah gaji', 'heroicon-m-user-group', fn (PaymentBatch $record, array $data) => PaymentBatchService::addPayroll($record, PayrollRun::findOrFail($data['run'])).' karyawan ditambahkan.', null, 'gray', [
                Select::make('run')->label('Penggajian')->options(fn () => PayrollRun::where('status', 'posted')->latest('id')->pluck('name', 'id'))->required(),
            ])->visible(fn (PaymentBatch $record) => $record->status === 'draft' && Perm::can('penggajian', 'proses')),
            Act::make('klaim', 'Tambah klaim', 'heroicon-m-receipt-percent', fn (PaymentBatch $record) => PaymentBatchService::addClaims($record).' klaim ditambahkan.')->visible($is('draft')),
            Act::make('lain', 'Tambah tujuan lain', 'heroicon-m-plus', fn (PaymentBatch $record, array $data) => PaymentBatchService::addOther($record, $data), 'Tujuan ditambahkan.', 'gray', [
                ...$bank(), TextInput::make('amount')->label('Jumlah')->numeric()->minValue(1)->required(), TextInput::make('remark')->label('Berita')->maxLength(40),
                Select::make('account_id')->label('Dicatat ke akun')->options(fn () => Account::where('is_group', false)->whereNotIn('subtype', ['kas', 'bank'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->code.' '.$a->name]))->searchable()->required(),
            ])->visible($is('draft')),
            Act::make('rekening', 'Perbaiki rekening', 'heroicon-m-pencil', fn (PaymentBatch $record, array $data) => PaymentBatchService::fixAccount($record, (int) $data['item'], $data), 'Rekening diperbarui, juga di data pemilik aslinya.', 'gray', [Select::make('item')->label('Tujuan')->options($items)->required(), ...$bank()])->visible(fn (PaymentBatch $record) => $is('draft')($record) && $record->count > 0),
            Act::make('keluarkan', 'Keluarkan tujuan', 'heroicon-m-minus', fn (PaymentBatch $record, array $data) => PaymentBatchService::remove($record, (int) $data['item']), 'Tujuan dikeluarkan.', 'gray', [Select::make('item')->label('Tujuan')->options($items)->required()])->visible(fn (PaymentBatch $record) => $is('draft')($record) && $record->count > 0),
            Act::make('nama', 'Periksa nama rekening', 'heroicon-m-identification', function (PaymentBatch $record) {
                $wrong = PaymentBatchService::checkNames($record);

                return $wrong ? 'Nama berbeda: '.implode(', ', array_slice($wrong, 0, 8)).'.' : 'Semua nama cocok dengan data bank.';
            })->visible(fn (PaymentBatch $record) => $record->bank_connection_id && $record->count > 0 && $run('draft', 'menunggu')($record)),
            Act::make('ajukan', 'Ajukan', 'heroicon-m-paper-airplane', fn (PaymentBatch $record) => PaymentBatchService::submit($record), 'Diajukan. Orang lain perlu menyetujuinya.', 'primary', [], 'Setelah diajukan, daftar ini tidak bisa diubah kecuali ditarik kembali.')->visible(fn (PaymentBatch $record) => $is('draft')($record) && $record->count > 0),
            Act::make('tarik', 'Tarik kembali', 'heroicon-m-arrow-uturn-left', fn (PaymentBatch $record) => PaymentBatchService::withdraw($record), 'Daftar kembali menjadi draf.')->visible($is('menunggu')),
            Act::make('setujui', 'Setujui', 'heroicon-m-check-badge', fn (PaymentBatch $record, array $data) => PaymentBatchService::approve($record, $data['sandi']), 'Disetujui. Belum ada uang yang dikirim.', 'success', [
                TextEntry::make('ringkas')->hiddenLabel()->state(fn (?PaymentBatch $record) => $record ? Rp::f($record->total).' ke '.$record->count.' tujuan dari '.$record->account?->name.'.' : ''),
                TextInput::make('sandi')->label('Kata sandi Anda')->password()->required()->autocomplete('current-password'),
            ])->visible(fn (PaymentBatch $record) => $record->status === 'menunggu' && Perm::can('akuntansi', 'setujui')),
            Act::make('kirim', 'Kirim ke bank', 'heroicon-m-bolt', fn (PaymentBatch $record) => PaymentBatchService::send($record), null, 'danger', [], 'Uang langsung berpindah dari rekening Anda dan tidak bisa ditarik kembali dari sini.')->visible(fn (PaymentBatch $record) => $record->bank_connection_id && $run('disetujui', 'dikirim')($record) && $has($record, 'siap')),
            Act::make('periksa', 'Periksa status', 'heroicon-m-arrow-path', fn (PaymentBatch $record) => PaymentBatchService::check($record))->visible(fn (PaymentBatch $record) => $run('dikirim')($record) && $has($record, 'periksa', 'dikirim')),
            Action::make('unduh')->label('Unduh berkas transfer')->icon('heroicon-m-arrow-down-tray')->color('gray')->action(fn (PaymentBatch $record) => Exporter::sheet(['Kode bank', 'Bank', 'Nomor rekening', 'Nama pemilik', 'Jumlah', 'Berita', 'Tujuan'], PaymentBatchService::rows($record), 'transfer-'.Str::slug($record->number)))->visible(fn (PaymentBatch $record) => $record->status === 'disetujui' && Perm::can('akuntansi', 'proses')),
            Act::make('tandai', 'Sudah saya bayar', 'heroicon-m-check', fn (PaymentBatch $record, array $data) => PaymentBatchService::markPaid($record, $data['tanggal']), null, 'primary', [DatePicker::make('tanggal')->label('Tanggal bayar')->default(now())->required()])->visible(fn (PaymentBatch $record) => ! $record->bank_connection_id && $run('disetujui')($record)),
            Act::make('catat', 'Catat ulang di buku', 'heroicon-m-book-open', fn (PaymentBatch $record) => PaymentBatchService::repost($record), null, 'primary')->visible(fn (PaymentBatch $record) => Perm::can('akuntansi', 'proses') && $record->items()->where('status', 'berhasil')->where('is_posted', false)->exists()),
            Act::make('ulangi', 'Buat daftar baru dari yang gagal', 'heroicon-m-arrow-path', fn (PaymentBatch $record) => redirect(PaymentBatchResource::getUrl('view', ['record' => PaymentBatchService::retry($record)])))->visible(fn (PaymentBatch $record) => $is('sebagian')($record)),
            Act::make('batalkan', 'Batalkan', 'heroicon-m-x-mark', fn (PaymentBatch $record) => PaymentBatchService::cancel($record), 'Daftar dibatalkan.', 'danger', [], true)->visible($is('draft', 'menunggu', 'disetujui')),
        ];
    }
}
