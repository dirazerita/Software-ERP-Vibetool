<?php

namespace App\Erp;

use App\Support\Kamus;
use App\Support\Rp;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ekspor daftar (sesuai saringan yang aktif) ke Excel, CSV, atau PDF. */
class Exporter
{
    public static function action(string $resource): ActionGroup
    {
        $make = fn (string $type, string $label) => Action::make('ekspor_'.$type)->label($label)->icon('heroicon-m-arrow-down-tray')
            ->action(fn ($livewire) => static::download($resource, $livewire->getFilteredSortedTableQuery(), $type));

        return ActionGroup::make([$make('xlsx', 'Excel (.xlsx)'), $make('csv', 'CSV'), $make('pdf', 'PDF')])->label('Ekspor')->icon('heroicon-m-arrow-down-tray')->button()->color('gray')->outlined();
    }

    /** @return F[] */
    public static function columns(string $resource): array
    {
        return array_values(array_filter($resource::fields(), fn (F $f) => ! in_array($f->type, ['lines', 'json', 'kv', 'file', 'image'], true)));
    }

    public static function value(F $f, $record): mixed
    {
        $value = data_get($record, $f->type === 'rel' ? $f->relation.'.'.$f->title : $f->key);

        return match (true) {
            $value instanceof \DateTimeInterface => $value->format($f->type === 'datetime' ? 'Y-m-d H:i' : 'Y-m-d'),
            $f->type === 'bool' => $value ? 'Ya' : 'Tidak',
            $f->type === 'select' => $f->options[$value] ?? $value,
            is_array($value) => implode(', ', array_filter($value, 'is_scalar')),
            default => $value,
        };
    }

    public static function download(string $resource, $query, string $type)
    {
        $fields = static::columns($resource);
        $head = array_map(fn (F $f) => $f->label, $fields);
        $name = Str::slug($resource::getPluralModelLabel()).'-'.now()->format('Ymd-His');
        $rows = function () use ($query, $fields) {
            foreach ($query->limit(50000)->lazy(500) as $record) {
                yield array_map(fn (F $f) => static::value($f, $record), $fields);
            }
        };
        if ($type === 'pdf') {
            $data = [];
            foreach ($rows() as $i => $row) {
                if ($i >= 1000) {
                    break;
                }
                $data[] = array_map(fn ($v, $f) => in_array($f->type, ['money', 'num', 'pct'], true) ? Rp::n($v) : $v, $row, $fields);
            }

            return static::pdf($resource::getPluralModelLabel(), $head, $data, $name, array_map(fn (F $f) => in_array($f->type, ['money', 'num', 'pct'], true), $fields));
        }

        return static::sheet($head, $rows(), $name, $type);
    }

    /** Cegah rumus berbahaya saat berkas dibuka di Excel. */
    public static function safe(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && str_contains('=+-@', $value[0]) && ! is_numeric($value) ? "'".$value : $value;
    }

    public static function sheet(array $head, iterable $rows, string $name, string $type = 'xlsx'): StreamedResponse
    {
        $head = Kamus::daftar($head);

        return response()->streamDownload(function () use ($head, $rows, $type) {
            if ($type === 'csv') {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $head, ',', '"', '');
                foreach ($rows as $row) {
                    fputcsv($out, array_map(static::safe(...), array_values($row)), ',', '"', '');
                }
                fclose($out);

                return;
            }
            $file = tempnam(sys_get_temp_dir(), 'erp');
            $writer = new Writer;
            $writer->openToFile($file);
            $writer->addRow(Row::fromValues($head));
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => is_scalar($v) || $v === null ? static::safe($v) : json_encode($v), array_values($row))));
            }
            $writer->close();
            readfile($file);
            unlink($file);
        }, "$name.$type");
    }

    public static function pdf(string $title, array $head, array $rows, string $name, array $right = [], string $sub = ''): StreamedResponse
    {
        $pdf = app('dompdf.wrapper')->loadHTML(Kamus::html(view('cetak.tabel', compact('title', 'head', 'rows', 'right', 'sub'))->render()))->setPaper('a4', count($head) > 6 ? 'landscape' : 'portrait');

        return response()->streamDownload(fn () => print ($pdf->output()), "$name.pdf");
    }
}
