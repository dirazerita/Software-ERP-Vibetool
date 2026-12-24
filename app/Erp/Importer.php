<?php

namespace App\Erp;

use App\Models\ImportBatch;
use App\Services\CsvReader;
use App\Support\Kamus;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/** Impor CSV ke data master. Judul kolom boleh memakai nama tampilan atau nama kolom. */
class Importer
{
    public static function action(string $resource): Action
    {
        $columns = collect(static::columns($resource))->map(fn (F $f) => e($f->label).($f->required ? ' *' : ''))->implode(', ');

        return Action::make('impor')->visible(fn () => $resource::canCreate())->label('Impor')->icon('heroicon-m-arrow-up-tray')->color('gray')->outlined()
            ->schema([
                FileUpload::make('berkas')->label('Berkas CSV')->disk('local')->directory('impor')->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])->required()
                    ->helperText(new HtmlString("Baris pertama berisi judul kolom. Yang dikenali: $columns.")),
                Select::make('kunci')->label('Bila data sudah ada')->options(['lewati' => 'Lewati', 'perbarui' => 'Perbarui'])->default('perbarui')->required(),
            ])->action(function (array $data) use ($resource) {
                $path = Storage::disk('local')->path($data['berkas']);
                $r = static::run($resource, $path, $data['kunci'] === 'perbarui');
                Storage::disk('local')->delete($data['berkas']);
                Notification::make()->title("Impor selesai: {$r->success} berhasil, {$r->failed} gagal")
                    ->body($r->errors ? implode("\n", array_slice($r->errors, 0, 5)) : null)->status($r->failed ? 'warning' : 'success')->persistent()->send();
            });
    }

    /** @return F[] */
    public static function columns(string $resource): array
    {
        return array_values(array_filter($resource::fields(), fn (F $f) => $f->inForm && ! in_array($f->type, ['lines', 'json', 'kv', 'file', 'image'], true)));
    }

    public static function run(string $resource, string $path, bool $update = true): ImportBatch
    {
        $rows = CsvReader::read($path);
        $batch = ImportBatch::create(['source' => class_basename($resource), 'filename' => basename($path), 'total' => count($rows), 'user_id' => auth()->id()]);
        $errors = [];
        $ok = 0;
        $model = $resource::getModel();
        $fields = static::columns($resource);
        $idKey = collect($fields)->first(fn (F $f) => in_array($f->key, ['sku', 'code', 'number'], true))?->key;
        $cache = [];
        foreach ($rows as $i => $row) {
            try {
                DB::transaction(function () use ($row, $resource, $fields, $model, $idKey, $update, &$cache) {
                    $data = [];
                    foreach ($fields as $f) {
                        $raw = $row[CsvReader::key($f->label)] ?? $row[CsvReader::key(Kamus::teks($f->label))] ?? $row[$f->key] ?? null;
                        if ($raw === null || trim((string) $raw) === '') {
                            continue;
                        }
                        $data[$f->key] = static::cast($f, trim((string) $raw), $model, $cache);
                    }
                    $existing = $idKey && isset($data[$idKey]) ? $model::where($idKey, $data[$idKey])->first() : null;
                    if ($existing) {
                        if ($update && ! $resource::canEdit($existing)) {
                            throw new \RuntimeException('tidak boleh diubah');
                        }
                        $update && $existing->update($data);

                        return;
                    }
                    if (! $resource::canCreate()) {
                        throw new \RuntimeException('tidak boleh menambah data');
                    }
                    foreach ($fields as $f) {
                        if ($f->required && ! isset($data[$f->key]) && $f->default === null) {
                            throw new \RuntimeException("{$f->label} kosong");
                        }
                    }
                    $model::create($data);
                });
                $ok++;
            } catch (\Throwable $e) {
                $errors[] = 'Baris '.($i + 2).': '.mb_substr($e->getMessage(), 0, 150);
            }
        }
        $batch->update(['success' => $ok, 'failed' => count($errors), 'errors' => array_slice($errors, 0, 200)]);

        return $batch;
    }

    protected static function cast(F $f, string $raw, string $model, array &$cache): mixed
    {
        return match ($f->type) {
            'money', 'num', 'pct' => CsvReader::number($raw) ?? throw new \RuntimeException("{$f->label} bukan angka"),
            'date', 'datetime' => CsvReader::date($raw) ?? throw new \RuntimeException("{$f->label} bukan tanggal"),
            'bool' => in_array(strtolower($raw), ['1', 'ya', 'yes', 'true', 'y', 'aktif'], true),
            'select' => array_key_exists($raw, $f->options) ? $raw : (array_search(strtolower($raw), array_map('strtolower', $f->options), true) ?: array_search(strtolower($raw), array_map('strtolower', Kamus::daftar($f->options)), true) ?: throw new \RuntimeException("{$f->label} \"$raw\" tidak dikenal")),
            'tags' => array_map('trim', explode(',', $raw)),
            'rel' => $cache[$f->key][$raw] ??= (function () use ($f, $raw, $model) {
                $related = (new $model)->{$f->relation}()->getRelated();
                $columns = array_filter([$f->title, ...array_intersect(['code', 'sku'], Schema::getColumnListing($related->getTable()))]);

                return $related->newQuery()->where(function ($q) use ($columns, $raw) {
                    foreach ($columns as $c) {
                        $q->orWhere($c, $raw);
                    }
                })->value('id') ?? throw new \RuntimeException("{$f->label} \"$raw\" tidak ditemukan");
            })(),
            default => mb_substr($raw, 0, 255),
        };
    }
}
