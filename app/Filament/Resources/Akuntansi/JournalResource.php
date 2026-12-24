<?php

namespace App\Filament\Resources\Akuntansi;

use App\Erp\Act;
use App\Erp\ErpResource;
use App\Erp\F;
use App\Erp\Pick;
use App\Exceptions\BizException;
use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Journal;
use App\Models\Partner;
use App\Models\Project;
use App\Services\Ledger;
use App\Support\Perm;
use App\Support\Rp;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class JournalResource extends ErpResource
{
    protected static ?string $model = Journal::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-book-open';

    public static ?string $module = 'akuntansi';

    public static ?string $cluster_ = 'Pencatatan';

    public static int $order = 20;

    public static array $names = ['Jurnal', 'Jurnal umum'];

    public static function fields(): array
    {
        return [
            F::text('number', 'Nomor')->search(),
            F::date('date', 'Tanggal')->filter(),
            F::text('description', 'Keterangan')->search(),
            F::select('type', 'Jenis', ['umum' => 'Umum', 'dokumen' => 'Dokumen', 'pembayaran' => 'Pembayaran', 'kas' => 'Kas', 'stok' => 'Stok', 'produksi' => 'Produksi', 'aset' => 'Aset', 'amortisasi' => 'Amortisasi', 'gaji' => 'Gaji', 'klaim' => 'Klaim', 'kasbon' => 'Kasbon', 'sewa' => 'Sewa', 'perawatan' => 'Perawatan', 'kurs' => 'Kurs', 'pendapatan' => 'Pendapatan kontrak', 'pajak' => 'Pajak', 'tutup' => 'Tutup buku', 'balik' => 'Jurnal balik'])->filter(),
            F::money('nilai', 'Nilai')->list()->column(fn ($c) => $c->state(fn (Journal $record) => $record->lines()->sum('debit'))->sortable(false)),
            F::status(['posted' => 'Diposting', 'dibalik' => 'Dibalik']),
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Jurnal manual lewat buku besar supaya keseimbangan dan kunci periode selalu diperiksa. */
    public static function store(array $data): Model
    {
        return Ledger::post(collect($data)->only(['date', 'description', 'branch_id'])->all(), collect($data['baris'])->map(fn ($b) => [$b['account_id'], $b['debit'], $b['credit'], collect($b)->only(['partner_id', 'cost_center_id', 'project_id', 'description'])->all()])->all())
            ?? throw new BizException('Isi nilai debit dan kreditnya.');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([Section::make()->columns(3)->schema([
            DatePicker::make('date')->label('Tanggal')->default(now())->required(),
            Select::make('branch_id')->label('Cabang')->options(fn () => Branch::pluck('name', 'id')),
            TextInput::make('description')->label('Keterangan')->required()->maxLength(255),
            Repeater::make('baris')->label('Baris jurnal')->columnSpanFull()->minItems(2)->defaultItems(2)->compact()->reorderable(false)->addActionLabel('Tambah baris')
                ->table([Repeater\TableColumn::make('Akun')->markAsRequired(), Repeater\TableColumn::make('Debit')->width('160px'), Repeater\TableColumn::make('Kredit')->width('160px'), Repeater\TableColumn::make('Mitra')->width('190px'), Repeater\TableColumn::make('Pusat biaya')->width('150px'), Repeater\TableColumn::make('Proyek')->width('150px'), Repeater\TableColumn::make('Keterangan')])
                ->schema([
                    Pick::accounts('account_id', 'Akun')->required(),
                    TextInput::make('debit')->label('Debit')->numeric()->default(0)->live(onBlur: true),
                    TextInput::make('credit')->label('Kredit')->numeric()->default(0)->live(onBlur: true),
                    Select::make('partner_id')->label('Mitra')->options(fn () => Partner::orderBy('name')->limit(500)->pluck('name', 'id'))->searchable(),
                    Select::make('cost_center_id')->label('Pusat biaya')->options(fn () => CostCenter::pluck('name', 'id')),
                    Select::make('project_id')->label('Proyek')->options(fn () => Project::pluck('name', 'id')),
                    TextInput::make('description')->maxLength(200)->label('Keterangan'),
                ]),
            Text::make(function (Get $get) {
                $d = collect($get('baris'))->sum(fn ($b) => (float) ($b['debit'] ?? 0));
                $c = collect($get('baris'))->sum(fn ($b) => (float) ($b['credit'] ?? 0));

                return 'Debit '.Rp::f($d).' · Kredit '.Rp::f($c).(abs($d - $c) < 0.01 ? ' · seimbang' : ' · selisih '.Rp::f($d - $c));
            })->columnSpanFull(),
        ])]);
    }

    public static function viewActions(): array
    {
        return [Act::make('balik', 'Balik jurnal', 'heroicon-m-arrow-uturn-left', fn (Journal $record, array $data) => Ledger::reverse($record, $data['date'], $data['alasan'])?->number.' dibuat sebagai jurnal balik.', null, 'danger', [
            DatePicker::make('date')->label('Tanggal')->default(now())->required(), TextInput::make('alasan')->label('Alasan')->required(),
        ])->visible(fn (Journal $record) => $record->status === 'posted' && in_array($record->type, ['umum', 'kurs'], true) && Perm::can('akuntansi', 'proses'))];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJournal::route('/'),
            'create' => Pages\CreateJournal::route('/baru'),
            'view' => Pages\ViewJournal::route('/{record}'),
            'edit' => Pages\EditJournal::route('/{record}/ubah'),
        ];
    }
}
