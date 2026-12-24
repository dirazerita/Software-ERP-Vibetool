<?php

namespace App\Filament\Pages\Laporan;

use App\Erp\ErpPage;
use App\Erp\Exporter;
use App\Models\SavedReport;
use App\Services\ReportBuilder;
use App\Support\Perm;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

class PembuatLaporan extends ErpPage
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-plus';

    protected static ?string $slug = 'pembuat-laporan';

    public static ?string $module = 'laporan';

    public static ?string $cluster_ = 'Laporan';

    public static int $order = 10;

    public static string $label = 'Buat laporan sendiri';

    protected string $view = 'erp.pembuat';

    #[Url]
    public ?string $id = null;

    public string $nama = '';

    public string $sumber = 'penjualan';

    public string $kelompok = 'pelanggan';

    public string $silang = '';

    public string $ukuran = 'total';

    public string $hitungan = 'sum';

    public string $grafik = 'batang';

    public ?string $dari = null;

    public ?string $sampai = null;

    public function mount(): void
    {
        $this->dari = now()->startOfYear()->format('Y-m-d');
        $this->sampai = now()->format('Y-m-d');
        if ($r = SavedReport::find((int) $this->id)) {
            $this->muat($r->id);
        }
    }

    public function updatedSumber(): void
    {
        $s = ReportBuilder::source($this->sumber);
        $this->kelompok = array_key_first($s['kelompok']);
        $this->ukuran = array_key_first($s['ukuran']);
        $this->silang = '';
    }

    public function muat(int $id): void
    {
        $r = SavedReport::findOrFail($id);
        $this->nama = $r->name;
        $this->sumber = $r->source;
        $this->kelompok = $r->group_by;
        $this->silang = $r->columns[0] ?? '';
        $this->ukuran = $r->measure;
        $this->hitungan = $r->aggregate;
        $this->grafik = $r->chart;
        $this->dari = $r->date_from?->format('Y-m-d') ?? $this->dari;
        $this->sampai = $r->date_to?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->id = (string) $r->id;
    }

    public function simpan(): void
    {
        abort_unless(Perm::can('laporan', 'buat'), 403);
        $this->validate(['nama' => 'required|max:100'], [], ['nama' => 'nama laporan']);
        $r = SavedReport::updateOrCreate(['id' => (int) $this->id ?: null], ['name' => $this->nama, 'source' => $this->sumber, 'group_by' => $this->kelompok, 'columns' => [$this->silang], 'measure' => $this->ukuran, 'aggregate' => $this->hitungan, 'chart' => $this->grafik, 'user_id' => auth()->id()]);
        $this->id = (string) $r->id;
        Notification::make()->title('Laporan disimpan.')->success()->send();
    }

    public function hapus(int $id): void
    {
        abort_unless(Perm::can('laporan', 'hapus'), 403);
        SavedReport::findOrFail($id)->delete();
    }

    public function unduh()
    {
        $t = ReportBuilder::run($this->sumber, $this->kelompok, $this->silang, $this->ukuran, $this->hitungan, $this->dari, $this->sampai);

        return Exporter::sheet($t['kolom'], array_column($t['baris'], 'sel'), Str::slug($this->nama ?: 'laporan'));
    }

    protected function getViewData(): array
    {
        return ['sumbers' => ReportBuilder::available(), 's' => ReportBuilder::source($this->sumber), 'hasil' => ReportBuilder::run($this->sumber, $this->kelompok, $this->silang, $this->ukuran, $this->hitungan, $this->dari, $this->sampai), 'tersimpan' => SavedReport::orderBy('name')->get()];
    }
}
