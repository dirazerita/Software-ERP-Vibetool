<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\AuditLog;
use Filament\Actions\Action;

class AuditLogResource extends ErpResource
{
    protected static ?string $model = AuditLog::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Pengawasan';

    public static int $order = 60;

    public static array $names = ['Jejak audit', 'Jejak audit'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('created_at', 'Waktu')->filter(),
            F::rel('user_id', 'Pengguna', 'user')->filter(),
            F::select('event', 'Tindakan', ['dibuat' => 'Dibuat', 'diubah' => 'Diubah', 'dihapus' => 'Dihapus'], ['dibuat' => 'success', 'diubah' => 'warning', 'dihapus' => 'danger'])->filter(),
            F::text('auditable_type', 'Data')->column(fn ($c) => $c->formatStateUsing(fn ($state) => class_basename($state))),
            F::text('label', 'Nomor/nama')->search(),
            F::text('ip', 'IP')->more(),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('rinci')->label('Rincian')->icon('heroicon-m-eye')->modalHeading(fn (AuditLog $record) => $record->label.' '.$record->event)->modalSubmitAction(false)->modalCancelActionLabel('Tutup')->modalContent(fn (AuditLog $record) => view('erp.audit', ['log' => $record]))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAuditLog::route('/'),
        ];
    }
}
