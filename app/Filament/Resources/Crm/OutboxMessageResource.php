<?php

namespace App\Filament\Resources\Crm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Jobs\SendOutbox;
use App\Models\OutboxMessage;
use App\Support\Perm;

class OutboxMessageResource extends ErpResource
{
    protected static ?string $model = OutboxMessage::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-inbox-stack';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Pemasaran';

    public static int $order = 50;

    public static array $names = ['Pesan keluar', 'Pesan keluar'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('created_at', 'Waktu')->filter(),
            F::select('channel', 'Saluran', ['email' => 'Email', 'whatsapp' => 'WhatsApp'])->filter(),
            F::text('recipient', 'Tujuan')->search(),
            F::text('subject', 'Subjek')->search(),
            F::text('body', 'Isi')->column(fn ($c) => $c->limit(50)),
            F::status(['antre' => 'Antre', 'terkirim' => 'Terkirim', 'gagal' => 'Gagal']),
            F::text('error', 'Masalah')->column(fn ($c) => $c->limit(50)->tooltip(fn (OutboxMessage $record) => $record->error)),
        ];
    }

    public static function rowActions(): array
    {
        return [
            Act::make('ulang', 'Kirim ulang', 'heroicon-m-arrow-path', function (OutboxMessage $record) {
                $record->update(['status' => 'antre']);
                SendOutbox::dispatch($record->id);
            }, 'Dikirim ulang.')->visible(fn (OutboxMessage $record) => $record->status === 'gagal' && Perm::can('crm', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageOutboxMessage::route('/'),
        ];
    }
}
