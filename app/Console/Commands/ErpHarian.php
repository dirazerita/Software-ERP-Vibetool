<?php

namespace App\Console\Commands;

use App\Exceptions\BizException;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Role;
use App\Services\AccountingService;
use App\Services\BookService;
use App\Services\IotService;
use App\Services\MarketingService;
use App\Services\ProductionService;
use App\Services\RevenueService;
use App\Services\SafetyService;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Throwable;

class ErpHarian extends Command
{
    protected $signature = 'erp:harian {--perusahaan= : Slug satu perusahaan saja}';

    protected $description = 'Transaksi berulang, langganan, penyusutan, amortisasi, perawatan, kampanye, dan pengingat';

    public function handle(): int
    {
        $ok = true;
        foreach (Company::where('is_active', true)->when($this->option('perusahaan'), fn ($q, $s) => $q->where('slug', $s))->get() as $company) {
            Tenant::run($company, function () use ($company, &$ok) {
                foreach ([
                    'transaksi berulang' => fn () => AccountingService::runRecurring(),
                    // Penyusutan bulan lalu dibukukan di awal bulan; menjalankan ulang tidak menggandakan.
                    'penyusutan' => fn () => now()->day <= 5 ? AccountingService::depreciate(now()->subMonthNoOverflow()->format('Y-m')) : 0,
                    'amortisasi' => fn () => now()->day <= 5 ? AccountingService::amortize(now()->subMonthNoOverflow()->format('Y-m')) : 0,
                    'pendapatan kontrak diakui' => fn () => RevenueService::due(),
                    'penyesuaian standar akuntansi' => fn () => now()->day <= 5 ? BookService::syncAll() : 0,
                    'perawatan' => fn () => ProductionService::planMaintenance(),
                    'kampanye' => fn () => Campaign::where('status', 'draft')->whereNotNull('scheduled_at')->where('scheduled_at', '<=', now())->get()->sum(fn ($c) => MarketingService::send($c)),
                    'bacaan alat lama dihapus' => fn () => IotService::prune(),
                    'pengingat K3' => fn () => SafetyService::remind(),
                    'pengingat' => fn () => $this->remind($company),
                ] as $name => $work) {
                    try {
                        $n = $work();
                        $n && $this->line("{$company->name}: $n $name");
                    } catch (BizException $e) {
                        $this->warn("{$company->name}: $name dilewati, {$e->getMessage()}");
                    } catch (Throwable $e) {
                        report($e);
                        $ok = false;
                        $this->error("{$company->name}: $name gagal, {$e->getMessage()}");
                    }
                }
            });
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** Satu pemberitahuan ringkas per hari untuk pemegang akses penuh dan keuangan. */
    protected function remind(Company $company): int
    {
        $late = Document::where('type', 'faktur_jual')->where('status', 'terbuka')->where('due_date', '<', now()->format('Y-m-d'))->get();
        $contracts = Contract::where('status', 'aktif')->whereNotNull('ends_at')->get()->filter(fn ($c) => $c->ends_at->copy()->subDays($c->notice_days)->isToday())->count();
        $lines = array_filter([
            $late->isNotEmpty() ? $late->count().' tagihan lewat tempo, '.Rp::short($late->sum(fn ($d) => ($d->total - $d->paid) * $d->rate)) : null,
            $contracts ? "$contracts kontrak segera berakhir" : null,
        ]);
        if (! $lines) {
            return 0;
        }
        $roles = Role::all()->filter(fn ($r) => array_intersect($r->permissions ?? [], ['*', 'akuntansi.*']))->pluck('id');
        $users = $company->users()->wherePivotIn('role_id', $roles)->get();
        Notification::make()->title($company->name)->body(implode('. ', $lines).'.')->warning()->sendToDatabase($users);

        return $users->count();
    }
}
