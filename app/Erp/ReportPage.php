<?php

namespace App\Erp;

use App\Models\Branch;
use App\Models\CostCenter;
use App\Models\Project;
use App\Services\BookService;
use App\Support\Rp;
use Filament\Actions\Action;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * Laporan dengan saringan tanggal, cetak, dan ekspor.
 * Turunannya mengembalikan daftar tabel: [judul, kolom, kanan, baris, grafik?].
 * Satu baris: ['sel' => [...], 'tebal' => bool, 'url' => ?string].
 */
abstract class ReportPage extends ErpPage
{
    protected string $view = 'erp.laporan';

    #[Url]
    public ?string $dari = null;

    #[Url]
    public ?string $sampai = null;

    #[Url]
    public ?string $cabang = null;

    #[Url]
    public ?string $pusat = null;

    #[Url]
    public ?string $proyek = null;

    #[Url]
    public ?string $buku = null;

    #[Url]
    public ?string $pilihan = null;

    /** Saringan yang dipakai: tanggal, sampai, dimensi, pilihan. */
    protected array $uses = ['tanggal'];

    protected string $note = '';

    public function mount(): void
    {
        $this->dari ??= now()->startOfMonth()->format('Y-m-d');
        $this->sampai ??= now()->format('Y-m-d');
        $this->clean();
    }

    public function updated(): void
    {
        $this->clean();
    }

    protected function clean(): void
    {
        foreach (['dari', 'sampai'] as $key) {
            $time = strtotime((string) $this->{$key});
            $this->{$key} = date('Y-m-d', $time ?: time());
        }
    }

    abstract public function tables(): array;

    /** Pilihan tambahan (mis. kelompok), kunci => label. */
    public function choices(): array
    {
        return [];
    }

    public function choiceLabel(): string
    {
        return 'Kelompokkan';
    }

    public function filters(): array
    {
        return ['branch_id' => (int) $this->cabang ?: null, 'cost_center_id' => (int) $this->pusat ?: null, 'project_id' => (int) $this->proyek ?: null] + (in_array('buku', $this->uses, true) && isset(BookService::options()[(int) $this->buku]) ? ['book_id' => (int) $this->buku] : []);
    }

    public function preset(string $key): void
    {
        [$from, $to] = match ($key) {
            'bulan_lalu' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'tahun' => [now()->startOfYear(), now()],
            'tahun_lalu' => [now()->subYear()->startOfYear(), now()->subYear()->endOfYear()],
            'kuartal' => [now()->startOfQuarter(), now()],
            default => [now()->startOfMonth(), now()],
        };
        $this->dari = $from->format('Y-m-d');
        $this->sampai = $to->format('Y-m-d');
    }

    protected static function row(array $cells, bool $bold = false, ?string $url = null): array
    {
        return ['sel' => $cells, 'tebal' => $bold, 'url' => $url];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('xlsx')->label('Excel')->icon('heroicon-m-arrow-down-tray')->color('gray')->outlined()->action(fn () => $this->export('xlsx')),
            Action::make('pdf')->label('PDF')->icon('heroicon-m-printer')->color('gray')->outlined()->action(fn () => $this->export('pdf')),
        ];
    }

    public function export(string $type)
    {
        $tables = $this->tables();
        $wide = max(1, ...array_map(fn ($t) => count($t['kolom']), $tables ?: [['kolom' => ['']]]));
        $rows = [];
        foreach ($tables as $t) {
            count($tables) > 1 && $rows[] = array_pad([$t['judul']], $wide, '');
            count($tables) > 1 && $rows[] = array_pad($t['kolom'], $wide, '');
            foreach ($t['baris'] as $r) {
                $rows[] = array_pad(array_map(fn ($v, $right) => $type === 'pdf' && $right && is_numeric($v) ? Rp::n($v) : $v, $r['sel'], array_pad($t['kanan'], count($r['sel']), false)), $wide, '');
            }
        }
        $head = count($tables) === 1 ? array_pad($tables[0]['kolom'], $wide, '') : array_pad([static::$label], $wide, '');
        $name = Str::slug(static::$label).'-'.$this->sampai;

        return $type === 'pdf'
            ? Exporter::pdf(static::$label, $head, $rows, $name, $tables[0]['kanan'] ?? [], $this->period())
            : Exporter::sheet($head, $rows, $name);
    }

    public function period(): string
    {
        $d = fn ($x) => date('d/m/Y', strtotime($x));

        return in_array('tanggal', $this->uses, true) ? $d($this->dari).' s/d '.$d($this->sampai) : (in_array('sampai', $this->uses, true) ? 'Per '.$d($this->sampai) : '');
    }

    protected function getViewData(): array
    {
        $dimensi = in_array('dimensi', $this->uses, true);

        return [
            'pakai' => $this->uses, 'catatan' => $this->note, 'tabel' => $this->tables(), 'opsi' => $this->choices(),
            'cabangs' => $dimensi ? Branch::orderBy('name')->pluck('name', 'id') : [], 'pusats' => $dimensi ? CostCenter::orderBy('name')->pluck('name', 'id') : [], 'proyeks' => $dimensi ? Project::orderBy('name')->pluck('name', 'id') : [],
            'bukus' => in_array('buku', $this->uses, true) ? BookService::options() : [],
        ];
    }
}
