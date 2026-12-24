<?php

namespace App\Erp;

use App\Exceptions\BizException;
use App\Models\BaseModel;
use App\Models\CustomField;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Induk semua layar data. Turunannya cukup menyebut modul, nama, dan daftar kolom. */
abstract class ErpResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    /** Kunci modul di App\Erp\Modules. */
    public static ?string $module = null;

    /** Kelompok di menu samping. */
    public static ?string $cluster_ = null;

    public static int $order = 50;

    public static bool $menu = true;

    /** Nama tunggal dan nama menu. */
    public static array $names = ['Data', 'Data'];

    /** Bisa ditambah, diubah, dihapus lewat formulir biasa? */
    public static bool $editable = true;

    public static bool $importable = false;

    /** @return F[] */
    abstract public static function fields(): array;

    /** @return Action[] */
    public static function rowActions(): array
    {
        return [];
    }

    public static function bulk(): array
    {
        return [];
    }

    /** Aturan tambahan apakah satu data masih boleh diubah. */
    public static function locked(Model $record): bool
    {
        return false;
    }

    /** Lengkapi data sebelum disimpan pertama kali. */
    public static function creating(array $data): array
    {
        return $data;
    }

    /** Ubah isian formulir sebelum disimpan (baru maupun ubah). */
    public static function saving(array $data): array
    {
        return $data;
    }

    /** Ubah data tersimpan sebelum ditampilkan di formulir. */
    public static function filling(array $data): array
    {
        return $data;
    }

    /** Dipanggil setelah data dan rincian barisnya tersimpan. */
    public static function saved(Model $record): void {}

    /** Cara menyimpan data baru; bisa diganti bila harus lewat layanan tertentu. */
    public static function store(array $data): Model
    {
        return static::getModel()::create($data);
    }

    /** Tombol tambahan di atas daftar. */
    public static function headerActions(): array
    {
        return [];
    }

    /** Tombol di halaman rincian. */
    public static function viewActions(): array
    {
        return [];
    }

    public static function permModule(): string
    {
        return Modules::ALL[static::$module][3] ?? 'pengaturan';
    }

    /** Alamat halaman mengikuti nama menunya. */
    public static function getSlug(?Panel $panel = null): string
    {
        return static::$slug ?? Str::slug(static::$names[1]);
    }

    public static function getModelLabel(): string
    {
        return static::$names[0];
    }

    public static function getPluralModelLabel(): string
    {
        return static::$names[1];
    }

    public static function getNavigationLabel(): string
    {
        return static::$names[1];
    }

    public static function hasTitleCaseModelLabel(): bool
    {
        return false;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof BaseModel ? $record->label() : null;
    }

    public static function canViewAny(): bool
    {
        return Perm::can(static::permModule(), 'lihat');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::$editable && Perm::can(static::permModule(), 'buat');
    }

    public static function canEdit(Model $record): bool
    {
        return static::$editable && ! static::locked($record) && Perm::can(static::permModule(), 'ubah');
    }

    public static function canDelete(Model $record): bool
    {
        return static::$editable && ! static::locked($record) && Perm::can(static::permModule(), 'hapus');
    }

    public static function canDeleteAny(): bool
    {
        return static::$editable && Perm::can(static::permModule(), 'hapus');
    }

    public static function form(Schema $schema): Schema
    {
        $sections = [];
        foreach (static::fields() as $f) {
            if ($f->inForm) {
                $sections[$f->section ?? ''][] = $f->toField();
            }
        }
        if ($custom = static::customFields()) {
            $sections['Kolom tambahan'] = $custom;
        }
        $out = [];
        foreach ($sections as $name => $fields) {
            $out[] = Section::make($name === '' ? null : $name)->schema($fields)->columns(['default' => 1, 'md' => 2, 'xl' => 3])->columnSpanFull()->compact();
        }

        return $schema->components($out)->columns(1);
    }

    /** Kolom tambahan buatan pengguna (Pengaturan > Kolom kustom). */
    public static function customFields(): array
    {
        $table = (new (static::getModel()))->getTable();

        return CustomField::where('entity', $table)->orderBy('id')->get()->map(function (CustomField $f) {
            $key = 'custom.'.$f->key;
            $c = match ($f->type) {
                'angka' => TextInput::make($key)->numeric(),
                'tanggal' => DatePicker::make($key),
                'pilihan' => Select::make($key)->options(array_combine($f->options ?? [], $f->options ?? [])),
                'ya_tidak' => Toggle::make($key)->inline(false),
                default => TextInput::make($key)->maxLength(255),
            };

            return $c->label($f->label)->required($f->required);
        })->all();
    }

    public static function table(Table $table): Table
    {
        $columns = [];
        $filters = [];
        foreach (static::fields() as $f) {
            if ($f->inTable && ! in_array($f->type, ['lines', 'json', 'kv', 'area', 'file'], true)) {
                $columns[] = $f->toColumn();
            }
            if ($filter = $f->toFilter()) {
                $filters[] = $filter;
            }
        }
        $entity = (new (static::getModel()))->getTable();
        foreach (CustomField::where('entity', $entity)->where('show_in_table', true)->get() as $f) {
            $columns[] = TextColumn::make('custom.'.$f->key)->label($f->label)->placeholder('-')->toggleable();
        }
        $pages = static::getPages();
        $actions = [];
        // Klik barisnya sudah membuka rincian, jadi tidak perlu tombol lihat.
        $actions = array_merge($actions, static::rowActions());
        if (static::$editable) {
            $actions[] = EditAction::make()->iconButton()->slideOver(! isset($pages['edit']))->visible(fn (Model $record) => static::canEdit($record))->authorize(fn (Model $record) => static::canEdit($record))
                ->mutateRecordDataUsing(fn (array $data) => static::filling($data))->mutateDataUsing(fn (array $data) => static::saving($data))->after(fn (Model $record) => static::saved($record));
            $actions[] = DeleteAction::make()->iconButton()->visible(fn (Model $record) => static::canDelete($record))->authorize(fn (Model $record) => static::canDelete($record))
                ->using(fn (Model $record) => static::remove($record));
        }

        return static::tableQuery($table->columns($columns)->filters($filters)->filtersFormColumns(2)->filtersTriggerAction(fn (Action $action, Table $table) => $action->badge($table->getActiveFiltersCount() ?: null))
            ->recordActions($actions)
            ->toolbarActions(static::bulk() ? [BulkActionGroup::make(static::bulk())] : [])
            ->defaultSort('id', 'desc')->striped()->persistFiltersInSession()
            ->recordUrl(isset($pages['view']) ? fn (Model $record) => static::getUrl('view', ['record' => $record]) : null)
            ->emptyStateHeading('Belum ada data')->emptyStateDescription(static::$editable ? 'Klik tombol tambah di kanan atas untuk mulai.' : null)
            ->paginationPageOptions([25, 50, 100]));
    }

    public static function tableQuery(Table $table): Table
    {
        return $table;
    }

    /** Hapus dengan aman: tolak bila datanya masih dipakai transaksi. */
    public static function remove(Model $record): bool
    {
        return Act::try(function () use ($record) {
            if ($used = References::usedBy($record)) {
                throw new BizException("Tidak bisa dihapus karena masih dipakai di $used. Nonaktifkan saja bila tidak dipakai lagi.");
            }
            $record->delete();
        });
    }

    /** Buka tindakan di kelompok tombol titik tiga. */
    protected static function group(array $actions): ActionGroup
    {
        return ActionGroup::make($actions)->label('Tindakan')->icon('heroicon-m-ellipsis-vertical');
    }

    public static function getGloballySearchableAttributes(): array
    {
        return [];
    }
}
