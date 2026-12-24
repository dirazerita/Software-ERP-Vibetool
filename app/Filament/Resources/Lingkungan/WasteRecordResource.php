<?php

namespace App\Filament\Resources\Lingkungan;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\WasteRecord;

class WasteRecordResource extends ErpResource
{
    protected static ?string $model = WasteRecord::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-trash';

    public static ?string $module = 'lingkungan';

    public static ?string $cluster_ = 'Limbah';

    public static int $order = 40;

    public static array $names = ['Catatan limbah', 'Catatan limbah'];

    public static bool $importable = true;

    public static function fields(): array
    {
        return [
            F::select('direction', 'Arah', ['masuk' => 'Masuk tempat simpan', 'keluar' => 'Diserahkan ke pengolah'])->req()->default('masuk')->filter(),
            F::date('date', 'Tanggal')->req()->default(fn () => now())->filter(),
            F::text('name', 'Jenis limbah')->req()->search(),
            F::text('code', 'Kode limbah B3')->search()->help('Kosongkan untuk limbah biasa.'),
            F::num('qty', 'Jumlah')->req(),
            F::text('unit', 'Satuan')->default('kg')->req(),
            F::text('source', 'Asal')->form(),
            F::rel('partner_id', 'Pengangkut atau pengolah', 'partner')->form(),
            F::text('manifest', 'Nomor manifes')->search(),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageWasteRecord::route('/'),
        ];
    }
}
