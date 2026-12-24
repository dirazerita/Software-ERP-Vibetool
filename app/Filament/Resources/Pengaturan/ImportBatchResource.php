<?php

namespace App\Filament\Resources\Pengaturan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\ImportBatch;
use Filament\Actions\Action;

class ImportBatchResource extends ErpResource
{
    protected static ?string $model = ImportBatch::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    public static ?string $module = 'pengaturan';

    public static ?string $cluster_ = 'Pengawasan';

    public static int $order = 61;

    public static array $names = ['Riwayat impor', 'Riwayat impor'];

    public static bool $editable = false;

    public static function fields(): array
    {
        return [
            F::datetime('created_at', 'Waktu')->filter(),
            F::text('source', 'Data')->search(),
            F::num('total', 'Baris'),
            F::num('success', 'Berhasil'),
            F::num('failed', 'Gagal'),
            F::rel('user_id', 'Pengguna', 'user'),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('galat')->label('Lihat kesalahan')->icon('heroicon-m-exclamation-triangle')->visible(fn (ImportBatch $record) => $record->failed > 0)->modalSubmitAction(false)->modalContent(fn (ImportBatch $record) => view('erp.daftar', ['items' => $record->errors ?? []]))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageImportBatch::route('/'),
        ];
    }
}
