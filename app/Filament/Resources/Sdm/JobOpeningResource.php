<?php

namespace App\Filament\Resources\Sdm;

use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\JobOpening;
use App\Support\Tenant;
use Filament\Actions\Action;

class JobOpeningResource extends ErpResource
{
    protected static ?string $model = JobOpening::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-megaphone';

    public static ?string $module = 'sdm';

    public static ?string $cluster_ = 'Rekrutmen';

    public static int $order = 40;

    public static array $names = ['Lowongan', 'Lowongan'];

    public static function fields(): array
    {
        return [
            F::text('title', 'Posisi')->req()->search(),
            F::rel('department_id', 'Departemen', 'department')->filter(),
            F::num('quota', 'Kebutuhan')->default(1)->req(),
            F::text('location', 'Lokasi'),
            F::date('closes_at', 'Ditutup'),
            F::area('description', 'Uraian dan syarat')->req(),
            F::select('status', 'Status', ['dibuka' => 'Dibuka', 'ditutup' => 'Ditutup'])->default('dibuka')->filter(),
        ];
    }

    public static function rowActions(): array
    {
        return [Action::make('halaman')->label('Halaman lamaran')->icon('heroicon-m-link')->url(fn (JobOpening $record) => route('karier', [Tenant::require()->slug, $record->slug]))->openUrlInNewTab()->visible(fn (JobOpening $record) => $record->status === 'dibuka')];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageJobOpening::route('/'),
        ];
    }
}
