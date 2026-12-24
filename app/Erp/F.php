<?php

namespace App\Erp;

use App\Models\User;
use App\Support\Rp;
use App\Support\Tenant;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Satu definisi kolom dipakai untuk formulir, tabel, saringan, impor, ekspor, dan API.
 * Contoh: F::rel('partner_id', 'Pelanggan', 'partner')->req()->filter()
 */
class F
{
    public bool $inForm = true;

    public bool $inTable = true;

    public bool $required = false;

    public bool $filterable = false;

    public bool $isSearchable = false;

    public bool $hiddenByDefault = false;

    public bool $sum = false;

    public bool $isReadOnly = false;

    public mixed $default = null;

    public ?string $help = null;

    public ?string $section = null;

    public int|string|null $span = null;

    public array $options = [];

    public array $colors = [];

    public ?string $relation = null;

    public string $title = 'name';

    public ?Closure $scope = null;

    public ?Closure $tuneForm = null;

    public ?Closure $tuneColumn = null;

    public ?Closure $optionsFrom = null;

    /** @var F[] */
    public array $children = [];

    public function __construct(public string $key, public string $label, public string $type) {}

    public static function text(string $key, string $label): static
    {
        return new static($key, $label, 'text');
    }

    public static function area(string $key, string $label): static
    {
        return (new static($key, $label, 'area'))->form()->full();
    }

    public static function money(string $key, string $label): static
    {
        return new static($key, $label, 'money');
    }

    public static function num(string $key, string $label): static
    {
        return new static($key, $label, 'num');
    }

    public static function pct(string $key, string $label): static
    {
        return new static($key, $label, 'pct');
    }

    public static function date(string $key, string $label): static
    {
        return new static($key, $label, 'date');
    }

    public static function datetime(string $key, string $label): static
    {
        return new static($key, $label, 'datetime');
    }

    public static function time(string $key, string $label): static
    {
        return new static($key, $label, 'time');
    }

    public static function bool(string $key, string $label): static
    {
        return new static($key, $label, 'bool');
    }

    public static function file(string $key, string $label): static
    {
        return new static($key, $label, 'file');
    }

    public static function image(string $key, string $label): static
    {
        return new static($key, $label, 'image');
    }

    public static function tags(string $key, string $label): static
    {
        return new static($key, $label, 'tags');
    }

    public static function kv(string $key, string $label): static
    {
        return (new static($key, $label, 'kv'))->form()->full();
    }

    public static function select(string $key, string $label, array $options, array $colors = []): static
    {
        $f = new static($key, $label, 'select');
        $f->options = $options;
        $f->colors = $colors;

        return $f;
    }

    /** Status: hanya tampil di tabel, berwarna, dan bisa disaring. */
    public static function status(array $options, array $colors = [], string $key = 'status', string $label = 'Status'): static
    {
        return static::select($key, $label, $options, $colors)->list()->filter();
    }

    public static function rel(string $key, string $label, string $relation, string $title = 'name', ?Closure $scope = null): static
    {
        $f = new static($key, $label, 'rel');
        $f->relation = $relation;
        $f->title = $title;
        $f->scope = $scope;

        return $f;
    }

    /** @param F[] $children */
    public static function lines(string $relation, string $label, array $children): static
    {
        $f = (new static($relation, $label, 'lines'))->form()->full();
        $f->children = $children;

        return $f;
    }

    /** @param F[] $children */
    public static function json(string $key, string $label, array $children): static
    {
        $f = (new static($key, $label, 'json'))->form()->full();
        $f->children = $children;

        return $f;
    }

    public function req(bool $yes = true): static
    {
        $this->required = $yes;

        return $this;
    }

    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    public function help(string $text): static
    {
        $this->help = $text;

        return $this;
    }

    public function section(string $name): static
    {
        $this->section = $name;

        return $this;
    }

    public function full(): static
    {
        $this->span = 'full';

        return $this;
    }

    public function span(int $n): static
    {
        $this->span = $n;

        return $this;
    }

    /** Hanya di formulir. */
    public function form(): static
    {
        $this->inTable = false;

        return $this;
    }

    /** Hanya di tabel. */
    public function list(): static
    {
        $this->inForm = false;

        return $this;
    }

    public function filter(): static
    {
        $this->filterable = true;

        return $this;
    }

    public function search(): static
    {
        $this->isSearchable = true;

        return $this;
    }

    /** Kolom tabel yang disembunyikan sampai dipilih pengguna. */
    public function more(): static
    {
        $this->hiddenByDefault = true;

        return $this;
    }

    public function total(): static
    {
        $this->sum = true;

        return $this;
    }

    public function ro(): static
    {
        $this->isReadOnly = true;

        return $this;
    }

    public function opts(Closure $from): static
    {
        $this->optionsFrom = $from;

        return $this;
    }

    public function tune(Closure $f): static
    {
        $this->tuneForm = $f;

        return $this;
    }

    public function column(Closure $f): static
    {
        $this->tuneColumn = $f;

        return $this;
    }

    public function toField(bool $inline = false): Field
    {
        $c = match ($this->type) {
            'area' => Textarea::make($this->key)->rows($inline ? 1 : 3)->autosize(),
            'money', 'num', 'pct' => TextInput::make($this->key)->numeric()->inputMode('decimal')
                ->prefix($this->type === 'money' && ! $inline ? 'Rp' : null)->suffix($this->type === 'pct' && ! $inline ? '%' : null),
            'date' => DatePicker::make($this->key)->native()->displayFormat('d/m/Y'),
            'datetime' => DateTimePicker::make($this->key)->seconds(false)->native(),
            'time' => TimePicker::make($this->key)->seconds(false)->native()->format('H:i'),
            'bool' => $inline ? Checkbox::make($this->key) : Toggle::make($this->key)->inline(false),
            'file' => FileUpload::make($this->key)->disk('local')->directory(fn () => 'berkas/'.Tenant::id())->maxSize(20480)->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/*', 'text/plain', 'text/csv', 'application/zip', 'application/msword', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'])->downloadable(),
            'image' => FileUpload::make($this->key)->disk('public')->directory('gambar')->maxSize(4096)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->visibility('public')->image(),
            'tags' => TagsInput::make($this->key),
            'kv' => KeyValue::make($this->key)->keyLabel('Nama')->valueLabel('Nilai')->addActionLabel('Tambah'),
            'select' => Select::make($this->key)->options($this->optionsFrom ?? $this->options)->native(count($this->options) <= 12 && ! $this->optionsFrom)->searchable(count($this->options) > 12 || (bool) $this->optionsFrom),
            'rel' => $this->relationField(),
            'lines', 'json' => $this->repeater(),
            default => TextInput::make($this->key)->maxLength(255),
        };
        $c->label($this->label);
        $this->required && $c->required();
        $this->default !== null && $c->default($this->default);
        $this->help && $c->helperText($this->help);
        $this->span && $c->columnSpan($this->span);
        $this->isReadOnly && $c->disabled()->dehydrated(false);
        if ($this->type === 'money' || $this->type === 'num' || $this->type === 'pct') {
            // Kosong berarti nol untuk kolom angka yang punya nilai bawaan.
            $c->dehydrateStateUsing(fn ($state) => $state === '' || $state === null ? ($this->default ?? null) : $state);
        }

        return $this->tuneForm ? (($this->tuneForm)($c) ?? $c) : $c;
    }

    protected function relationField(): Select
    {
        return Select::make($this->key)
            ->relationship($this->relation, $this->title, fn (Builder $query) => $this->scoped($query))
            ->getOptionLabelFromRecordUsing(fn ($record) => static::optionLabel($record, $this->title))
            ->searchable(static::searchColumns($this->title))->preload()->optionsLimit(50);
    }

    /** Pengguna tidak punya kolom perusahaan, jadi dibatasi lewat keanggotaannya. */
    protected function scoped(Builder $query): Builder
    {
        if ($query->getModel() instanceof User) {
            $query->whereHas('companies', fn ($q) => $q->where('companies.id', Tenant::id()));
        }

        return $this->scope ? (($this->scope)($query) ?? $query) : $query;
    }

    public static function optionLabel($record, string $title): string
    {
        $attrs = $record->getAttributes();
        $code = $attrs['sku'] ?? $attrs['code'] ?? null;

        return $title === 'name' && $code ? $code.' · '.$record->name : (string) $record->{$title};
    }

    protected static function searchColumns(string $title): array|bool
    {
        return true;
    }

    protected function repeater(): Repeater
    {
        $fields = array_values(array_filter($this->children, fn (F $f) => $f->inForm));
        $r = Repeater::make($this->key)
            ->table(array_map(function (F $f) {
                $column = TableColumn::make($f->label)->markAsRequired($f->required);

                return is_int($f->span) ? $column->width($f->span.'px') : $column;
            }, $fields))
            ->schema(array_map(function (F $f) {
                $span = $f->span;
                $f->span = null;
                $c = $f->toField(true);
                $f->span = $span;

                return $c;
            }, $fields))
            ->compact()->addActionLabel('Tambah baris')->defaultItems($this->type === 'lines' && $this->required ? 1 : 0)->reorderable(false);

        return $this->type === 'lines' ? $r->relationship() : $r;
    }

    public function toColumn(): Column
    {
        $name = $this->type === 'rel' ? $this->relation.'.'.$this->title : $this->key;
        $c = match ($this->type) {
            'money' => TextColumn::make($name)->formatStateUsing(fn ($state, $record) => Rp::f($state, $record->currency ?? 'IDR'))->alignEnd()->sortable(),
            'num' => TextColumn::make($name)->formatStateUsing(fn ($state) => Rp::n($state, 4))->alignEnd()->sortable(),
            'pct' => TextColumn::make($name)->formatStateUsing(fn ($state) => Rp::n($state, 2).'%')->alignEnd()->sortable(),
            'date' => TextColumn::make($name)->date('d/m/Y')->sortable(),
            'datetime' => TextColumn::make($name)->dateTime('d/m/Y H:i')->sortable(),
            'bool' => IconColumn::make($name)->boolean(),
            'image' => ImageColumn::make($name)->disk('public')->circular(),
            'select' => TextColumn::make($name)->badge()->formatStateUsing(fn ($state) => $this->labels()[$state] ?? $state)->color(fn ($state) => $this->colors[$state] ?? static::statusColor($state)),
            default => TextColumn::make($name)->limit(60)->sortable($this->type === 'text' && ! str_contains($name, '.')),
        };
        $c->label($this->label);
        if ($this->isSearchable) {
            $c->searchable();
        }
        if ($this->hiddenByDefault) {
            $c->toggleable(isToggledHiddenByDefault: true);
        }
        if ($this->sum) {
            $c->summarize(Sum::make()->label('Jumlah')->formatStateUsing(fn ($state) => $this->type === 'money' ? Rp::f($state) : Rp::n($state)));
        }
        $c->placeholder('-');

        return $this->tuneColumn ? (($this->tuneColumn)($c) ?? $c) : $c;
    }

    protected function labels(): array
    {
        return $this->options ?: ($this->optionsFrom ? (array) app()->call($this->optionsFrom) : []);
    }

    public static function statusColor(?string $state): string
    {
        return match ($state) {
            'selesai', 'disetujui', 'aktif', 'posted', 'lulus', 'dibayar', 'lunas', 'cocok', 'terkirim', 'menang', 'hadir', 'diterima', 'diterapkan', 'cair', 'ditandatangani' => 'success',
            'terbuka', 'berjalan', 'direncanakan', 'dikerjakan', 'proses', 'dijadwalkan', 'buka', 'dibuka' => 'info',
            'menunggu', 'terlambat', 'sebagian', 'antre', 'tinggi', 'usulan', 'belum cair', 'tertunda' => 'warning',
            'batal', 'ditolak', 'gagal', 'kalah', 'alpa', 'mendesak', 'berakhir' => 'danger',
            default => 'gray',
        };
    }

    public function toFilter(): ?BaseFilter
    {
        if (! $this->filterable) {
            return null;
        }

        return match ($this->type) {
            'select' => SelectFilter::make($this->key)->label($this->label)->options($this->optionsFrom ?? $this->options)->multiple(),
            'rel' => SelectFilter::make($this->key)->label($this->label)->relationship($this->relation, $this->title, fn (Builder $query) => $this->scoped($query))->searchable()->preload(),
            'bool' => TernaryFilter::make($this->key)->label($this->label),
            'date', 'datetime' => Filter::make($this->key)->schema([
                DatePicker::make('dari')->label($this->label.' dari'), DatePicker::make('sampai')->label($this->label.' sampai'),
            ])->query(fn (Builder $query, array $data) => $query
                ->when($data['dari'] ?? null, fn ($q, $d) => $q->where($this->key, '>=', $d))
                ->when($data['sampai'] ?? null, fn ($q, $d) => $q->where($this->key, '<=', $this->type === 'datetime' ? $d.' 23:59:59' : $d)))
                ->indicateUsing(fn (array $data) => ($data['dari'] ?? null) || ($data['sampai'] ?? null) ? $this->label.': '.($data['dari'] ?? '...').' s/d '.($data['sampai'] ?? '...') : null),
            'text' => SelectFilter::make($this->key)->label($this->label)->searchable()->options(fn ($livewire) => $livewire::getResource()::getEloquentQuery()->whereNotNull($this->key)->where($this->key, '!=', '')->distinct()->orderBy($this->key)->limit(200)->pluck($this->key, $this->key)->all()),
            default => null,
        };
    }
}
