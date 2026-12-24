<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\QualityCheck;
use App\Services\ProductionService;
use App\Support\Perm;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;

class QualityCheckResource extends ErpResource
{
    protected static ?string $model = QualityCheck::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Mutu dan mesin';

    public static int $order = 41;

    public static array $names = ['Pemeriksaan mutu', 'Pemeriksaan mutu'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::select('stage', 'Tahap', ['masuk' => 'Barang masuk', 'proses' => 'Dalam proses', 'akhir' => 'Barang jadi'])->req()->default('proses')->filter(),
            F::rel('product_id', 'Produk', 'product')->req()->filter()->search(),
            F::rel('quality_plan_id', 'Rencana mutu', 'qualityPlan')->form(),
            F::text('lot_number', 'Lot/seri'),
            F::num('qty', 'Diperiksa')->req()->default(1),
            F::num('qty_pass', 'Lulus')->list(),
            F::num('qty_fail', 'Gagal')->list(),
            F::rel('employee_id', 'Pemeriksa', 'employee'),
            F::json('results', 'Hasil ukur', [F::text('nama', 'Parameter')->req(), F::text('standar', 'Standar'), F::text('hasil', 'Hasil')]),
            F::status(['menunggu' => 'Menunggu', 'lulus' => 'Lulus', 'sebagian' => 'Lulus sebagian', 'gagal' => 'Gagal']),
            F::area('notes', 'Catatan'),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'menunggu';
    }

    public static function rowActions(): array
    {
        return [Act::make('putuskan', 'Putuskan', 'heroicon-m-check-badge', fn (QualityCheck $record, array $data) => ProductionService::decideQuality($record, (float) $data['gagal'], $data['tindak'] ?? null), 'Hasil pemeriksaan disimpan.', 'primary', [
            TextInput::make('gagal')->label('Jumlah gagal')->numeric()->default(0)->required()->live(onBlur: true),
            Select::make('tindak')->label('Tindak lanjut barang gagal')->options(['reject' => 'Pindah ke gudang reject', 'kerja_ulang' => 'Kerjakan ulang', 'terima' => 'Terima dengan catatan', 'kembalikan' => 'Kembalikan ke pemasok'])->default('reject')->visible(fn (Get $get) => $get('gagal') > 0),
        ])->visible(fn (QualityCheck $record) => $record->status === 'menunggu' && Perm::can('manufaktur', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageQualityCheck::route('/'),
        ];
    }
}
