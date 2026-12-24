<?php

namespace App\Filament\Pages\Studio;

use App\Erp\Act;
use App\Erp\ErpPage;
use App\Erp\Exporter;
use App\Erp\StudioForm;
use App\Models\StudioModule;
use App\Models\StudioRecord;
use App\Services\StudioService;
use App\Support\Perm;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class Aplikasi extends ErpPage implements HasTable
{
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $slug = 'aplikasi';

    public static ?string $module = 'studio';

    public static int $order = 1;

    public static string $label = 'Semua aplikasi';

    protected string $view = 'erp.aplikasi';

    #[Url]
    public ?string $m = null;

    #[Url]
    public string $tampil = 'daftar';

    #[Url]
    public string $kelompok = '';

    #[Url]
    public string $nilai = '';

    public static function canAccess(): bool
    {
        return Perm::can('studio') || StudioService::mine()->isNotEmpty();
    }

    protected ?StudioModule $app = null;

    protected function app(): ?StudioModule
    {
        if (! $this->m) {
            return null;
        }
        $this->app ??= StudioModule::where('slug', $this->m)->first();
        abort_unless($this->app && StudioService::can($this->app) && ($this->app->is_active || StudioService::designer()), 404);

        return $this->app;
    }

    public function mount(): void
    {
        $this->app();
    }

    public function getTitle(): string
    {
        return $this->app()?->name ?? static::$label;
    }

    public function getSubheading(): ?string
    {
        return $this->app()?->description;
    }

    protected function query(): Builder
    {
        return StudioRecord::query()->where('studio_module_id', $this->app()?->id ?? 0);
    }

    protected function isi(StudioRecord $r): array
    {
        return $r->data ?? [];
    }

    public function table(Table $table): Table
    {
        $m = $this->app();
        if (! $m) {
            return $table->query(fn () => $this->query())->columns([]);
        }
        $ubah = StudioService::can($m, 'ubah');

        return $table->query(fn () => $this->query())->columns(StudioForm::columns($m))->filters(StudioForm::filters($m))->filtersFormColumns(2)
            ->searchable()->searchUsing(fn (Builder $query, string $search) => $query->whereLike('search', '%'.mb_strtolower($search).'%'))
            ->defaultSort('id', 'desc')->striped()->recordAction('rincian')->paginationPageOptions([25, 50, 100])
            ->recordActions([
                $this->rincianAksi($m),
                ...($ubah ? [ActionGroup::make([
                    ...array_map(fn ($s) => Act::make('tahap_'.md5($s['nama']), $s['nama'], 'heroicon-m-arrow-right', fn (StudioRecord $record) => StudioService::move($m, $record, $s['nama']), 'Tahap diperbarui.')->visible(fn (StudioRecord $record) => in_array($s['nama'], array_column(StudioService::nextStates($m, $record), 'nama'), true)), $m->statuses ?? []),
                    Act::make('ubah', 'Ubah', 'heroicon-m-pencil-square', fn (StudioRecord $record, array $data) => StudioService::save($m, $data, $record) ? null : null, 'Perubahan disimpan.', 'gray', StudioForm::sections($m->fields))->fillForm(fn (StudioRecord $record) => $this->isi($record))->slideOver()->modalWidth('3xl')->modalSubmitActionLabel('Simpan')->visible(fn (StudioRecord $record) => StudioService::designer() || ! StudioService::locked($m, $record)),
                    Act::make('salin', 'Salin', 'heroicon-m-document-duplicate', fn (array $data) => StudioService::save($m, $data) ? null : null, 'Salinan disimpan.', 'gray', StudioForm::sections($m->fields))->fillForm(fn (StudioRecord $record) => $this->isi($record))->slideOver()->modalWidth('3xl')->modalSubmitActionLabel('Simpan'),
                    Act::make('hapus', 'Hapus', 'heroicon-m-trash', fn (StudioRecord $record) => StudioService::remove($m, $record), 'Data dihapus.', 'danger', [], true)->visible(fn (StudioRecord $record) => StudioService::designer() || ! StudioService::locked($m, $record)),
                ])->label('Tindakan')] : []),
            ])
            ->emptyStateHeading('Belum ada data')->emptyStateDescription($ubah ? 'Klik tombol tambah di kanan atas untuk mulai.' : null);
    }

    protected function rincianAksi(StudioModule $m): Action
    {
        return Action::make('rincian')->label('Rincian')->icon('heroicon-m-eye')->iconButton()->slideOver()->modalWidth('3xl')->modalHeading(fn (StudioRecord $record) => $record->label())
            ->modalContent(fn (StudioRecord $record) => view('erp.aplikasi-rincian', ['m' => $m, 'r' => $record]))->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
            ->extraModalFooterActions([Action::make('cetak')->label('Cetak')->icon('heroicon-m-printer')->color('gray')->url(fn (StudioRecord $record) => route('cetak.studio', $record))->openUrlInNewTab()]);
    }

    protected function getHeaderActions(): array
    {
        $m = $this->app();
        if (! $m) {
            return [Action::make('rancang')->label('Buat aplikasi')->icon('heroicon-m-plus')->url(fn () => Rancang::getUrl())->visible(StudioService::designer())];
        }
        $ekspor = fn (string $type, string $label) => Action::make('ekspor_'.$type)->label($label)->icon('heroicon-m-arrow-down-tray')->action(fn () => $this->unduh($type));

        return [
            ActionGroup::make([
                $ekspor('xlsx', 'Excel (.xlsx)'), $ekspor('csv', 'CSV'),
                Action::make('formulir')->label('Buka formulir umum')->icon('heroicon-m-globe-alt')->url(fn () => route('studio.formulir', $m->token))->openUrlInNewTab()->visible($m->public_form),
                Action::make('rancangan')->label('Ubah rancangan')->icon('heroicon-m-pencil-square')->url(fn () => Rancang::getUrl(['a' => $m->id]))->visible(StudioService::designer()),
            ])->label('Lainnya')->button()->color('gray')->outlined(),
            Act::make('tambah', 'Tambah', 'heroicon-m-plus', fn (array $data) => StudioService::save($m, $data)->number.' disimpan.', null, 'primary', StudioForm::sections($m->fields))->slideOver()->modalWidth('3xl')->modalSubmitActionLabel('Simpan')->visible(StudioService::can($m, 'ubah')),
        ];
    }

    public function unduh(string $type)
    {
        $m = $this->app();
        $fields = array_values(array_filter($m->fields, fn ($f) => ! in_array($f['jenis'], ['tabel', 'foto', 'berkas'], true)));
        $rows = function () use ($fields) {
            foreach ($this->getFilteredSortedTableQuery()->limit(50000)->lazy(500) as $r) {
                yield [$r->number, ...array_map(fn ($f) => is_numeric($v = $r->data[$f['key']] ?? null) && in_array($f['jenis'], StudioService::NUMERIC, true) ? $v + 0 : StudioService::show($f, $v), $fields), $r->status, $r->created_at->format('Y-m-d H:i')];
            }
        };

        return Exporter::sheet(['Nomor', ...array_column($fields, 'label'), 'Tahap', 'Dibuat'], $rows(), $m->slug.'-'.now()->format('Ymd-His'), $type === 'csv' ? 'csv' : 'xlsx');
    }

    public function move(int $id, string $tahap): void
    {
        Act::try(fn () => StudioService::move($this->app(), $this->query()->findOrFail($id), $tahap));
    }

    protected function getViewData(): array
    {
        $m = $this->app();
        if (! $m) {
            return ['aplikasi' => null, 'daftar' => StudioService::mine()->map(fn ($x) => [$x, StudioRecord::where('studio_module_id', $x->id)->count()])];
        }
        $lihat = $this->tampil === 'papan' && $m->statuses ? 'papan' : ($this->tampil === 'ringkasan' ? 'ringkasan' : 'daftar');
        $out = ['aplikasi' => $m, 'lihat' => $lihat];
        if ($lihat === 'papan') {
            $rows = $this->query()->latest('id')->limit(600)->get()->groupBy('status');
            $out['kolom'] = array_map(fn ($s) => $s + ['kartu' => $rows[$s['nama']] ?? collect()], $m->statuses);
            $out['kecil'] = array_slice(array_values(array_filter($m->fields, fn ($f) => $f['tabel'] && ! in_array($f['jenis'], ['tabel', 'foto', 'berkas', 'ya_tidak'], true))), 0, 3);
        }
        if ($lihat === 'ringkasan') {
            $by = collect($m->fields)->whereIn('jenis', ['pilihan', 'data', 'tanggal', 'waktu'])->pluck('label', 'key')->all();
            $out['pilihan'] = ($m->statuses ? ['_tahap' => 'Tahap'] : []) + ['_bulan' => 'Bulan dibuat'] + $by;
            $out['angka'] = collect($m->fields)->whereIn('jenis', StudioService::NUMERIC)->pluck('label', 'key')->all();
            $g = isset($out['pilihan'][$this->kelompok]) ? $this->kelompok : array_key_first($out['pilihan']);
            $n = isset($out['angka'][$this->nilai]) ? $this->nilai : null;
            $out += ['g' => $g, 'n' => $n, 'baris' => StudioService::summary($m, $g, $n), 'uang' => (bool) (($f = collect($m->fields)->firstWhere('key', $n)) && ($f['jenis'] === 'uang' || ($f['uang'] ?? false)))];
        }

        return $out;
    }
}
