<?php

namespace App\Filament\Pages;

use App\Erp\DocumentResource;
use App\Erp\Modules;
use App\Filament\Resources\Dokumen\ContractResource;
use App\Filament\Resources\Layanan\VehicleResource;
use App\Filament\Resources\Sdm\EmployeeResource;
use App\Models\Account;
use App\Models\Activity;
use App\Models\Announcement;
use App\Models\Approval;
use App\Models\Attendance;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Ticket;
use App\Models\Vehicle;
use App\Services\ApprovalService;
use App\Services\FinancialReports;
use App\Services\Ledger;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class Beranda extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $slug = '/';

    protected static ?string $title = 'Beranda';

    protected string $view = 'erp.beranda';

    public static ?string $module = null;

    public function getTitle(): string
    {
        return Tenant::get()->name ?? 'Beranda';
    }

    public function getSubheading(): string
    {
        return now()->translatedFormat(app()->getLocale() === 'zh_CN' ? 'Y年n月j日 l' : 'l, j F Y');
    }

    /** Aktivitas saya ditandai selesai dari daftar pengingat. */
    public function selesai(int $id): void
    {
        Activity::where('user_id', auth()->id())->findOrFail($id)->update(['done_at' => now()]);
    }

    protected function getViewData(): array
    {
        return [
            'modul' => collect(Modules::visible())->map(fn ($m, $key) => [...$m, 'url' => Modules::url($key)])->filter(fn ($m) => $m['url'])->all(),
            'angka' => $this->figures(), 'grafik' => $this->chart(), 'pengingat' => $this->reminders(),
            'setuju' => Approval::with('approvable')->where('status', 'menunggu')->latest('id')->limit(100)->get()->filter(fn ($a) => $a->approvable && ApprovalService::canDecide($a))->count(),
            'aktivitas' => Activity::with('subject')->where('user_id', auth()->id())->whereNull('done_at')->where('due_at', '<=', now()->addDays(7))->orderBy('due_at')->limit(8)->get(),
            'umum' => Announcement::where('published_at', '<=', now())->latest('published_at')->limit(3)->get(),
        ];
    }

    /** @return array<int, array{0: string, 1: string, 2: string, 3: ?string}> label, nilai, keterangan, url */
    protected function figures(): array
    {
        $out = [];
        $month = now()->startOfMonth()->format('Y-m-d');
        $today = now()->format('Y-m-d');
        $sales = fn ($from, $to) => (float) Document::where('type', 'faktur_jual')->where('is_dp', false)->whereIn('status', ['terbuka', 'selesai'])->whereBetween('date', [$from, $to])->sum(DB::raw('(total - tax_total) * rate'));
        if (Perm::can('penjualan')) {
            $now = $sales($month, $today);
            $last = $sales(now()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'), now()->subMonthNoOverflow()->format('Y-m-d'));
            $out[] = ['Penjualan bulan ini', Rp::short($now), $last > 0 ? sprintf('%+.0f%% dari tanggal sama bulan lalu', ($now - $last) / $last * 100) : 'Belum ada pembanding', Penjualan\LaporanPenjualan::getUrl()];
            $open = (int) Document::where('type', 'pesanan_jual')->where('status', 'terbuka')->count();
            $out[] = ['Pesanan berjalan', (string) $open, 'Belum selesai dikirim atau ditagih', Penjualan\PesananBelumKirim::getUrl()];
        }
        if (Perm::can('akuntansi')) {
            $due = fn ($type) => Document::where('type', $type)->where('status', 'terbuka');
            $sum = fn ($q) => (float) $q->sum(DB::raw('(total - paid) * rate'));
            $out[] = ['Saldo kas dan bank', Rp::short(Ledger::balance(Account::whereIn('subtype', ['kas', 'bank'])->pluck('id')->all(), $today)), 'Per hari ini', Akuntansi\PrakiraanKas::getUrl()];
            $out[] = ['Piutang', Rp::short($sum($due('faktur_jual'))), Rp::short($sum($due('faktur_jual')->where('due_date', '<', $today))).' lewat jatuh tempo', Akuntansi\UmurPiutang::getUrl()];
            $out[] = ['Hutang', Rp::short($sum($due('faktur_beli'))), Rp::short($sum($due('faktur_beli')->where('due_date', '<=', now()->addDays(7)->format('Y-m-d')))).' jatuh tempo 7 hari', Akuntansi\UmurPiutang::getUrl(['pilihan' => 'faktur_beli'])];
            $out[] = ['Laba bulan ini', Rp::short(FinancialReports::income($month, $today)['laba_bersih']), 'Sebelum jurnal penyesuaian', Akuntansi\LabaRugi::getUrl()];
        }
        if (Perm::can('persediaan')) {
            $out[] = ['Nilai stok', Rp::short((float) Product::where('type', 'stok')->sum('stock_value')), Product::where('type', 'stok')->where('is_active', true)->where('min_stock', '>', 0)->whereColumn('qty_on_hand', '<=', 'min_stock')->count().' barang perlu dipesan', Persediaan\PerluDipesan::getUrl()];
        }
        if (Perm::can('manufaktur')) {
            $out[] = ['Produksi berjalan', (string) ProductionOrder::where('status', 'berjalan')->count(), ProductionOrder::whereIn('status', ['direncanakan', 'berjalan'])->where('planned_end', '<', $today)->count().' lewat jadwal', Manufaktur\LantaiProduksi::getUrl()];
        }
        if (Perm::can('layanan')) {
            $out[] = ['Tiket terbuka', (string) Ticket::whereNull('resolved_at')->count(), Ticket::whereNull('resolved_at')->where('sla_due_at', '<', now())->count().' lewat batas waktu', Layanan\KinerjaTiket::getUrl()];
        }
        if (Perm::can('sdm')) {
            $out[] = ['Karyawan aktif', (string) Employee::where('status', 'aktif')->count(), Attendance::where('date', $today)->whereNotNull('check_in')->count().' sudah absen hari ini', Sdm\RekapAbsensi::getUrl()];
        }

        return $out;
    }

    /** Penjualan dan pembelian 12 bulan terakhir. */
    protected function chart(): ?array
    {
        $types = array_filter(['Penjualan' => Perm::can('penjualan') ? 'faktur_jual' : null, 'Pembelian' => Perm::can('pembelian') ? 'faktur_beli' : null]);
        if (! $types) {
            return null;
        }
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'))->all();
        $series = [];
        foreach ($types as $name => $type) {
            $sum = array_fill_keys($months, 0.0);
            foreach (Document::where('type', $type)->where('is_dp', false)->whereIn('status', ['terbuka', 'selesai'])->where('date', '>=', $months[0].'-01')->groupBy('date')->selectRaw('date, SUM((total - tax_total) * rate) as nilai')->toBase()->get() as $row) {
                $key = substr($row->date, 0, 7);
                isset($sum[$key]) && $sum[$key] += (float) $row->nilai;
            }
            $series[$name] = array_values($sum);
        }

        return array_sum(array_map('array_sum', $series)) > 0 ? ['jenis' => 'batang', 'label' => $months, 'seri' => $series] : null;
    }

    /** Hal yang perlu diperhatikan, paling mendesak dulu. */
    protected function reminders(): array
    {
        $out = [];
        $add = function ($tone, $text, $when, $url) use (&$out) {
            $out[] = ['nada' => $tone, 'teks' => $text, 'kapan' => $when, 'url' => $url];
        };
        $soon = now()->addDays(30)->format('Y-m-d');
        if (Perm::can('akuntansi')) {
            foreach (Document::with('partner')->where('type', 'faktur_jual')->where('status', 'terbuka')->where('due_date', '<', now()->format('Y-m-d'))->orderBy('due_date')->limit(4)->get() as $d) {
                $add('buruk', "Tagihan {$d->number} {$d->partner?->name} ".Rp::short(($d->total - $d->paid) * $d->rate), 'Lewat '.(int) $d->due_date->diffInDays(now()).' hari', DocumentResource::link($d));
            }
        }
        if (Perm::can('dokumen')) {
            foreach (Contract::whereIn('status', ['aktif'])->whereNotNull('ends_at')->where('ends_at', '<=', $soon)->orderBy('ends_at')->limit(3)->get() as $c) {
                $add('awas', 'Kontrak '.$c->title.' berakhir', $c->ends_at->format('d/m/Y'), ContractResource::getUrl('index'));
            }
        }
        if (Perm::can('sdm')) {
            foreach (Employee::where('status', 'aktif')->whereNotNull('contract_ends_at')->where('contract_ends_at', '<=', $soon)->orderBy('contract_ends_at')->limit(3)->get() as $e) {
                $add('awas', 'Kontrak kerja '.$e->name.' berakhir', $e->contract_ends_at->format('d/m/Y'), EmployeeResource::getUrl('view', ['record' => $e]));
            }
        }
        if (Perm::can('layanan')) {
            foreach (Vehicle::where('status', 'aktif')->where(fn ($q) => $q->where('tax_due', '<=', $soon)->orWhere('kir_due', '<=', $soon)->orWhere('insurance_due', '<=', $soon))->limit(3)->get() as $v) {
                $first = collect(['Pajak' => $v->tax_due, 'KIR' => $v->kir_due, 'Asuransi' => $v->insurance_due])->filter()->sort();
                $add('awas', $first->keys()->first().' kendaraan '.$v->plate, $first->first()->format('d/m/Y'), VehicleResource::getUrl('index'));
            }
        }

        return $out;
    }
}
