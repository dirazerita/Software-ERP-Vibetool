<?php

namespace App\Filament\Resources\Crm;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Activity;
use App\Support\Perm;
use Filament\Forms\Components\Textarea;

class ActivityResource extends ErpResource
{
    protected static ?string $model = Activity::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    public static ?string $module = 'crm';

    public static ?string $cluster_ = 'Prospek';

    public static int $order = 30;

    public static array $names = ['Aktivitas', 'Aktivitas'];

    public static function fields(): array
    {
        return [
            F::select('kind', 'Jenis', ['tugas' => 'Tugas', 'telepon' => 'Telepon', 'rapat' => 'Rapat', 'kunjungan' => 'Kunjungan', 'email' => 'Email'])->req()->default('telepon')->filter(),
            F::text('title', 'Judul')->req()->search(),
            F::datetime('due_at', 'Jadwal')->req()->filter()->default(fn () => now()->addDay()),
            F::rel('user_id', 'Petugas', 'user')->req()->filter()->default(fn () => auth()->id()),
            F::text('subject_label', 'Terkait')->list()->column(fn ($c) => $c->state(fn (Activity $record) => $record->subject?->label())->sortable(false)),
            F::datetime('done_at', 'Selesai')->list(),
            F::area('notes', 'Catatan'),
            F::area('result', 'Hasil'),
        ];
    }

    public static function rowActions(): array
    {
        return [
            Act::make('selesai', 'Selesai', 'heroicon-m-check', fn (Activity $record, array $data) => $record->update(['done_at' => now(), 'result' => $data['result'] ?? null]) ? 'Aktivitas selesai.' : null, null, 'success', [Textarea::make('result')->label('Hasil')])->visible(fn (Activity $record) => ! $record->done_at && Perm::can('crm', 'ubah')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageActivity::route('/'),
        ];
    }
}
