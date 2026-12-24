<?php

namespace App\Erp\Pages;

use App\Erp\Act;
use App\Erp\Exporter;
use App\Erp\F;
use App\Models\Account;
use App\Models\CustomField;
use App\Models\Document;
use App\Models\Location;
use App\Models\Product;
use App\Models\WorkCenter;
use App\Services\ApprovalService;
use App\Support\Rp;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

/** Halaman rincian: data, baris, lalu diskusi, lampiran, aktivitas, dan jejak audit. */
abstract class ViewPage extends ViewRecord
{
    protected string $view = 'erp.rincian';

    public function getTitle(): string|Htmlable
    {
        return $this->record->label();
    }

    protected function getHeaderActions(): array
    {
        $r = static::getResource();

        return [
            ...$r::viewActions(),
            EditAction::make()->color('gray')->visible(fn () => $r::canEdit($this->record)),
            DeleteAction::make()->outlined()->visible(fn () => $r::canDelete($this->record))->using(fn ($record) => $r::remove($record))->successRedirectUrl($r::getUrl('index')),
        ];
    }

    /** Keputusan persetujuan dari halaman rincian. */
    public function decide(int $approvalId, bool $yes): void
    {
        $approval = $this->record->approvals()->findOrFail($approvalId);
        Act::try(fn () => ApprovalService::decide($approval, $yes)) && Notification::make()->title($yes ? 'Disetujui.' : 'Ditolak.')->success()->send();
        $this->record->refresh();
    }

    /** @return array<int, array{label: string, nilai: string, lebar: bool}> */
    public function rows(): array
    {
        $out = [];
        foreach (static::getResource()::fields() as $f) {
            if (in_array($f->type, ['lines', 'json', 'image', 'file', 'kv'], true) || $f->tuneColumn && ! $f->inForm) {
                continue;
            }
            $value = Exporter::value($f, $this->record);
            if ($value === null || $value === '') {
                continue;
            }
            $out[] = ['label' => $f->label, 'nilai' => $this->show($f, $value), 'lebar' => $f->type === 'area'];
        }
        foreach (CustomField::where('entity', $this->record->getTable())->get() as $f) {
            $value = $this->record->custom[$f->key] ?? null;
            $value !== null && $value !== '' && $out[] = ['label' => $f->label, 'nilai' => is_bool($value) ? ($value ? 'Ya' : 'Tidak') : (string) $value, 'lebar' => false];
        }

        return $out;
    }

    public function show(F $f, mixed $value): string
    {
        return match (true) {
            $f->type === 'money' => Rp::f($value, $this->record->currency ?? 'IDR'),
            $f->type === 'num' => Rp::n($value, 4),
            $f->type === 'pct' => Rp::n($value).'%',
            $f->type === 'date' => Carbon::parse($value)->format('d/m/Y'),
            $f->type === 'datetime' => Carbon::parse($value)->format('d/m/Y H:i'),
            default => (string) $value,
        };
    }

    /** Tabel rincian baris dari definisi F::lines dan F::json. */
    public function tables(): array
    {
        $out = [];
        foreach (static::getResource()::fields() as $f) {
            if (! in_array($f->type, ['lines', 'json'], true)) {
                continue;
            }
            $items = $f->type === 'lines' ? $this->record->{$f->key} : collect($this->record->{$f->key} ?? [])->map(fn ($x) => (object) $x);
            if ($items->isEmpty()) {
                continue;
            }
            $children = array_values(array_filter($f->children, fn (F $c) => $items->contains(fn ($i) => ! in_array(Exporter::value($c, $i), [null, ''], true))));
            $out[] = [
                'judul' => $f->label, 'kolom' => array_map(fn (F $c) => $c->label, $children), 'kanan' => array_map(fn (F $c) => in_array($c->type, ['money', 'num', 'pct'], true), $children),
                'baris' => $items->map(fn ($i) => array_map(function (F $c) use ($i) {
                    $v = Exporter::value($c, $i);

                    return $v === null || $v === '' ? '' : $this->show($c, $c->type === 'select' && $c->optionsFrom ? $this->lookup($c->key, $v) : $v);
                }, $children))->all(),
            ];
        }

        return $out;
    }

    protected function lookup(string $key, mixed $id): string
    {
        return match ($key) {
            'location_id', 'to_location_id' => Location::find($id)?->code ?? '',
            'document_id' => Document::find($id)?->number ?? '',
            'work_center_id' => WorkCenter::find($id)?->name ?? '',
            'account_id' => Account::find($id)?->name ?? '',
            'product_id', 'pengganti_id' => Product::find($id)?->name ?? '',
            default => (string) $id,
        };
    }

    /** Potongan tampilan tambahan khusus tabel tertentu. */
    public function extra(): ?string
    {
        $view = 'erp.rincian.'.$this->record->getTable();

        return view()->exists($view) ? $view : null;
    }
}
