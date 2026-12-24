<?php

namespace App\Erp;

use App\Models\StudioModule;
use App\Models\StudioRecord;
use App\Services\StudioService;
use App\Support\Tenant;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/** Mengubah rancangan Studio menjadi isian formulir dan kolom tabel. */
class StudioForm
{
    /** @return array<int, Section> */
    public static function sections(array $fields): array
    {
        $groups = [];
        foreach ($fields as $f) {
            $groups[$f['bagian'] ?? ''][] = $f['jenis'] === 'rumus' ? static::formula($f, $fields) : static::input($f);
        }

        return collect($groups)->map(fn ($c, $name) => Section::make($name === '' ? null : $name)->schema($c)->columns(['default' => 1, 'md' => 2])->columnSpanFull()->compact())->values()->all();
    }

    /** Hasil hitungan ikut berubah selama formulir diisi; yang disimpan tetap dihitung ulang di server. */
    protected static function formula(array $f, array $fields): TextEntry
    {
        return TextEntry::make('_'.$f['key'])->label($f['label'])->helperText($f['bantuan'])->state(function (Get $get) use ($f, $fields) {
            $in = [];
            foreach ($fields as $x) {
                $v = $x['jenis'] === 'rumus' ? null : $get($x['key']);
                $in[$x['key']] = $x['jenis'] === 'tabel' ? array_values((array) $v) : $v;
            }

            return StudioService::show($f, StudioService::compute($fields, $in)[$f['key']]) ?: '0';
        });
    }

    protected static function input(array $f, bool $inline = false): Field
    {
        $live = in_array($f['jenis'], ['angka', 'uang', 'persen'], true);
        $c = match ($f['jenis']) {
            'paragraf' => Textarea::make($f['key'])->rows(4)->maxLength(20000),
            'angka', 'uang', 'persen' => TextInput::make($f['key'])->numeric()->inputMode('decimal')->prefix($f['jenis'] === 'uang' && ! $inline ? 'Rp' : null)->suffix($f['jenis'] === 'persen' && ! $inline ? '%' : null),
            'tanggal' => DatePicker::make($f['key'])->native(), 'waktu' => DateTimePicker::make($f['key'])->seconds(false)->native(), 'jam' => TimePicker::make($f['key'])->seconds(false)->native(),
            'ya_tidak' => $inline ? Checkbox::make($f['key']) : Toggle::make($f['key'])->inline(false),
            'pilihan' => Select::make($f['key'])->options(array_combine($f['pilihan'], $f['pilihan'])),
            'banyak' => CheckboxList::make($f['key'])->options(array_combine($f['pilihan'], $f['pilihan']))->columns(2),
            'data' => Select::make($f['key'])->searchable()->options(fn () => StudioService::lookup($f['tujuan']))->getSearchResultsUsing(fn (string $search) => StudioService::lookup($f['tujuan'], $search))->getOptionLabelUsing(fn ($value) => $value ? StudioService::show($f, $value) : null),
            'foto' => FileUpload::make($f['key'])->disk('local')->directory(fn () => 'studio/'.Tenant::id())->visibility('private')->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192),
            'berkas' => FileUpload::make($f['key'])->disk('local')->directory(fn () => 'studio/'.Tenant::id())->visibility('private')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/csv', 'text/plain', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->maxSize(20480),
            'tabel' => static::table($f),
            default => TextInput::make($f['key'])->maxLength(255),
        };
        $c->label($f['label'])->required($f['wajib']);
        $live && $c->live(onBlur: true);
        in_array($f['jenis'], ['ya_tidak', 'pilihan'], true) && $c->live();
        $f['jenis'] === 'tabel' || $c->default(StudioService::initial($f));
        ($f['bantuan'] ?? null) && ! $inline && $c->helperText($f['bantuan']);
        ! $inline && ($f['lebar'] || $f['jenis'] === 'tabel') && $c->columnSpanFull();

        return $c;
    }

    protected static function table(array $f): Repeater
    {
        return Repeater::make($f['key'])->table(array_map(fn ($c) => TableColumn::make($c['label'])->markAsRequired($c['wajib']), $f['kolom']))
            ->schema(array_map(fn ($c) => $c['jenis'] === 'rumus' ? TextEntry::make('_'.$c['key'])->hiddenLabel()->state(function (Get $get) use ($c, $f) {
                $row = [];
                foreach ($f['kolom'] as $x) {
                    $row[$x['key']] = $x['jenis'] === 'rumus' ? null : $get($x['key']);
                }

                return StudioService::show($c, StudioService::compute([$f], [$f['key'] => [$row]])[$f['key']][0][$c['key']]) ?: '0';
            }) : static::input($c, true), $f['kolom']))
            ->compact()->addActionLabel('Tambah baris')->defaultItems($f['wajib'] ? 1 : 0)->reorderable(false)->live();
    }

    /** @return array<int, Column> */
    public static function columns(StudioModule $m): array
    {
        $out = [TextColumn::make('number')->label('Nomor')->sortable()->weight('medium')];
        foreach ($m->fields as $f) {
            if (! $f['tabel'] || in_array($f['jenis'], ['tabel', 'foto', 'berkas'], true)) {
                continue;
            }
            $num = in_array($f['jenis'], StudioService::NUMERIC, true);
            $c = $f['jenis'] === 'ya_tidak' ? IconColumn::make('data.'.$f['key'])->boolean() : TextColumn::make('data.'.$f['key'])->state(fn (StudioRecord $record) => StudioService::show($f, $record->data[$f['key']] ?? null))->wrap();
            $num && $c->alignEnd();
            $out[] = $c->label($f['label'])->placeholder('-')->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw(StudioService::sql($f['key'], $num).' '.($direction === 'desc' ? 'desc' : 'asc')));
        }
        if ($m->statuses) {
            $out[] = TextColumn::make('status')->label('Tahap')->badge()->color(fn ($state) => StudioService::state($m, $state)['warna'] ?? 'gray')->sortable();
        }
        $out[] = TextColumn::make('created_at')->label('Dibuat')->dateTime('d/m/Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true);

        return $out;
    }

    /** @return array<int, BaseFilter> */
    public static function filters(StudioModule $m): array
    {
        $out = $m->statuses ? [SelectFilter::make('status')->label('Tahap')->multiple()->options(array_combine($n = array_column($m->statuses, 'nama'), $n))] : [];
        foreach ($m->fields as $f) {
            if (! $f['saring']) {
                continue;
            }
            $sql = StudioService::sql($f['key']);
            $x = match ($f['jenis']) {
                'pilihan' => SelectFilter::make('f_'.$f['key'])->options(array_combine($f['pilihan'], $f['pilihan'])),
                'data' => SelectFilter::make('f_'.$f['key'])->searchable()->options(fn () => StudioService::lookup($f['tujuan'], '', 300)),
                'ya_tidak' => SelectFilter::make('f_'.$f['key'])->options(['ya' => 'Ya', 'tidak' => 'Tidak']),
                'tanggal', 'waktu' => Filter::make('f_'.$f['key'])->schema([DatePicker::make('dari')->label($f['label'].' dari'), DatePicker::make('sampai')->label($f['label'].' sampai')]),
                default => null,
            };
            if (! $x) {
                continue;
            }
            $out[] = $x->label($f['label'])->query(fn (Builder $query, array $data) => match ($f['jenis']) {
                'tanggal', 'waktu' => $query->when($data['dari'] ?? null, fn ($q, $v) => $q->whereRaw("$sql >= ?", [$v]))->when($data['sampai'] ?? null, fn ($q, $v) => $q->whereRaw("$sql <= ?", [$v.' 23:59'])),
                'ya_tidak' => blank($data['value'] ?? null) ? $query : $query->whereRaw($data['value'] === 'ya' ? "$sql in ('1', 'true')" : "($sql is null or $sql not in ('1', 'true'))"),
                default => blank($data['value'] ?? null) ? $query : $query->whereRaw("$sql = ?", [(string) $data['value']]),
            });
        }

        return $out;
    }
}
