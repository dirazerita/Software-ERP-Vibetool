<?php

namespace App\Filament\Resources\Proyek;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Models\Project;
use App\Services\ProjectService;
use App\Support\Perm;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Model;

class ProjectResource extends ErpResource
{
    protected static ?string $model = Project::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    public static ?string $module = 'proyek';

    public static ?string $cluster_ = 'Proyek';

    public static int $order = 10;

    public static array $names = ['Proyek', 'Proyek'];

    public static function fields(): array
    {
        return [
            F::text('code', 'Kode')->list()->search(),
            F::text('name', 'Nama')->req()->search(),
            F::rel('partner_id', 'Pelanggan', 'partner', 'name', fn ($q) => $q->where('is_customer', true))->filter(),
            F::rel('manager_id', 'Manajer', 'manager')->filter(),
            F::date('starts_at', 'Mulai')->default(fn () => now()),
            F::date('ends_at', 'Selesai'),
            F::money('contract_value', 'Nilai kontrak')->default(0)->total(),
            F::money('budget', 'Anggaran biaya')->default(0)->form()->help('Terisi otomatis dari RAB bila RAB diisi.'),
            F::pct('retention_pct', 'Retensi')->default(0)->form(),
            F::pct('progress', 'Progres')->list(),
            F::select('status', 'Status', ['rencana' => 'Rencana', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'batal' => 'Batal'])->default('berjalan')->filter(),
            F::area('description', 'Keterangan'),
            F::lines('budgets', 'RAB', [
                F::text('group', 'Kelompok')->span(150),
                F::text('description', 'Uraian')->req(),
                F::select('kind', 'Jenis', ['material' => 'Material', 'tenaga' => 'Tenaga', 'alat' => 'Alat', 'subkon' => 'Subkontraktor', 'lain' => 'Lain-lain'])->default('material')->span(150),
                F::num('qty', 'Volume')->default(1)->req()->span(110),
                F::text('unit', 'Satuan')->span(100),
                F::money('price', 'Harga satuan')->default(0)->req()->span(160),
            ]),
            F::lines('milestones', 'Termin penagihan', [
                F::text('name', 'Termin')->req(),
                F::pct('percent', 'Persen')->default(0)->span(110),
                F::money('amount', 'Nilai (bila tetap)')->default(0)->span(170),
                F::pct('progress_required', 'Syarat progres')->default(0)->span(130),
                F::date('due_date', 'Rencana')->span(160),
            ]),
        ];
    }

    public static function saved(Model $record): void
    {
        foreach ($record->budgets as $b) {
            $b->update(['total' => round($b->qty * $b->price, 2)]);
        }
        $total = $record->budgets()->sum('total');
        $total > 0 && $record->update(['budget' => $total]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code'];
    }

    public static function viewActions(): array
    {
        return [
            Act::make('tagih', 'Tagih termin', 'heroicon-m-document-currency-dollar', function (Project $record, array $data) {
                $doc = ProjectService::billMilestone($record->milestones()->findOrFail($data['termin']));

                return redirect(\App\Filament\Resources\Penjualan\InvoiceResource::getUrl('view', ['record' => $doc]));
            }, null, 'primary', [Select::make('termin')->label('Termin')->required()->options(fn (?Project $record) => $record?->milestones()->where('status', 'belum')->pluck('name', 'id') ?? [])])->visible(fn () => Perm::can('proyek', 'proses')),
            Act::make('jam', 'Tagih jam kerja', 'heroicon-m-clock', fn (Project $record) => redirect(\App\Filament\Resources\Penjualan\InvoiceResource::getUrl('view', ['record' => ProjectService::billTimesheets($record)])), null, 'gray', [], 'Semua jam kerja yang disetujui dan bisa ditagih akan dimasukkan ke satu faktur draf.')->visible(fn () => Perm::can('proyek', 'proses')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProject::route('/'),
            'create' => Pages\CreateProject::route('/baru'),
            'view' => Pages\ViewProject::route('/{record}'),
            'edit' => Pages\EditProject::route('/{record}/ubah'),
        ];
    }
}
