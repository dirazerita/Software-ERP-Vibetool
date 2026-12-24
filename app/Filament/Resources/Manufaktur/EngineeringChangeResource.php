<?php

namespace App\Filament\Resources\Manufaktur;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\EngineeringChange;
use App\Services\ProductionService;
use App\Services\ProductService;
use App\Support\Perm;
use Illuminate\Database\Eloquent\Model;

class EngineeringChangeResource extends ErpResource
{
    protected static ?string $model = EngineeringChange::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    public static ?string $module = 'manufaktur';

    public static ?string $cluster_ = 'Rancangan';

    public static int $order = 12;

    public static array $names = ['Perubahan rekayasa', 'Perubahan rekayasa (ECN)'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->list()->search(),
            F::rel('bom_id', 'BOM', 'bom', 'code')->req(),
            F::text('title', 'Judul')->req()->search(),
            F::area('reason', 'Alasan')->req(),
            F::json('changes', 'Perubahan', [
                F::select('aksi', 'Aksi', ['ubah' => 'Ubah jumlah', 'tambah' => 'Tambah bahan', 'hapus' => 'Hapus bahan', 'ganti' => 'Ganti bahan'])->req()->default('ubah')->span(150),
                F::select('product_id', 'Bahan', [])->req()->opts(fn () => ProductService::options()),
                F::select('pengganti_id', 'Diganti dengan', [])->opts(fn () => ProductService::options()),
                F::num('qty', 'Jumlah baru')->span(120),
            ]),
            F::status(['draft' => 'Diusulkan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak', 'diterapkan' => 'Diterapkan']),
        ];
    }

    public static function locked(Model $record): bool
    {
        return $record->status !== 'draft';
    }

    public static function rowActions(): array
    {
        return [
            Act::make('setuju', 'Setujui', 'heroicon-m-check', fn (EngineeringChange $record) => $record->update(['status' => 'disetujui', 'user_id' => auth()->id()]) ? 'Disetujui.' : null, null, 'success', [], true)->visible(fn (EngineeringChange $record) => $record->status === 'draft' && Perm::can('manufaktur', 'setujui')),
            Act::make('tolak', 'Tolak', 'heroicon-m-x-mark', fn (EngineeringChange $record) => $record->update(['status' => 'ditolak']) ? 'Ditolak.' : null, null, 'danger', [], true)->visible(fn (EngineeringChange $record) => $record->status === 'draft' && Perm::can('manufaktur', 'setujui')),
            Act::make('terapkan', 'Terapkan', 'heroicon-m-bolt', fn (EngineeringChange $record) => 'BOM versi '.ProductionService::applyChange($record)->version.' aktif.', null, 'primary', [], 'BOM versi baru dibuat dan langsung dipakai untuk produksi berikutnya.')->visible(fn (EngineeringChange $record) => $record->status === 'disetujui' && Perm::can('manufaktur', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageEngineeringChange::route('/'),
        ];
    }
}
