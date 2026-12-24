<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\JournalLine;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\Rental;
use App\Models\ServiceOrder;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\Timesheet;
use App\Support\Once;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Proyek, layanan, tiket, dan sewa. */
class ProjectService
{
    public const SLA_HOURS = ['rendah' => 72, 'sedang' => 24, 'tinggi' => 8, 'mendesak' => 2];

    /** Progres proyek = rata-rata tertimbang progres tugas. */
    public static function refreshProgress(?Project $project): void
    {
        if (! $project) {
            return;
        }
        $tasks = Task::where('project_id', $project->id)->whereNull('parent_id')->where('status', '!=', 'batal')->get();
        $weight = $tasks->sum('weight');
        $project->update(['progress' => $weight > 0 ? round($tasks->sum(fn ($t) => $t->weight * $t->progress) / $weight, 2) : 0]);
    }

    /** Selaraskan status dan progres tugas, lalu progres proyeknya. */
    public static function taskSaved(Task $task): void
    {
        if ($task->status === 'selesai' && (! $task->done_at || $task->progress < 100)) {
            $task->update(['progress' => 100, 'done_at' => $task->done_at ?? now()]);
        } elseif ($task->status !== 'selesai' && $task->done_at) {
            $task->update(['done_at' => null, 'progress' => min(90, $task->progress)]);
        }
        if ($task->parent) {
            $children = Task::where('parent_id', $task->parent_id)->where('status', '!=', 'batal')->get();
            $weight = $children->sum('weight');
            $weight > 0 && $task->parent->update(['progress' => (int) round($children->sum(fn ($c) => $c->weight * $c->progress) / $weight)]);
        }
        static::refreshProgress($task->project);
    }

    /** Pendapatan, biaya, dan laba proyek dari buku besar ditambah tenaga dari timesheet. */
    public static function profit(Project $project): array
    {
        $sum = fn (string $type) => (float) JournalLine::where('project_id', $project->id)->whereHas('account', fn ($q) => $q->where('type', $type))->selectRaw('COALESCE(SUM(credit - debit),0) v')->value('v');
        $income = $sum('pendapatan');
        $cost = -$sum('beban');
        $labor = (float) Timesheet::where('project_id', $project->id)->whereIn('status', ['disetujui', 'ditagih'])->sum('cost');
        $ordered = (float) Document::where('project_id', $project->id)->where('type', 'pesanan_beli')->where('status', 'terbuka')->sum(DB::raw('total * rate'));

        return ['pendapatan' => $income, 'biaya' => $cost, 'tenaga' => $labor, 'komitmen' => $ordered, 'laba' => $income - $cost - $labor, 'anggaran' => (float) $project->budget,
            'sisa_anggaran' => $project->budget - $cost - $labor, 'margin' => $income > 0 ? round(($income - $cost - $labor) / $income * 100, 1) : null];
    }

    /** Kurva S: progres rencana dan realisasi per minggu, dalam persen bobot. */
    public static function sCurve(Project $project): array
    {
        $tasks = Task::where('project_id', $project->id)->whereNull('parent_id')->whereNotNull('due_date')->where('status', '!=', 'batal')->get();
        $total = $tasks->sum('weight');
        if (! $total) {
            return [];
        }
        $start = Carbon::parse($project->starts_at ?? $tasks->min('starts_at') ?? $tasks->min('due_date'))->startOfWeek();
        $end = Carbon::parse($tasks->max('due_date'))->max($project->ends_at ?? $tasks->max('due_date'))->endOfWeek();
        $step = max(1, (int) ceil($start->diffInWeeks($end) / 26));
        $out = [];
        for ($d = $start->copy()->endOfWeek(); $d <= $end->copy()->addDay(); $d->addWeeks($step)) {
            $plan = $tasks->sum(function ($t) use ($d) {
                $from = Carbon::parse($t->starts_at ?? $t->due_date);
                $span = max(1, $from->diffInDays($t->due_date) + 1);

                return $t->weight * min(1, max(0, ($from->diffInDays($d, false) + 1) / $span));
            });
            $actual = $d->copy()->startOfWeek() > now() ? null : $tasks->sum(fn ($t) => $t->done_at && $t->done_at <= $d ? $t->weight : ($t->starts_at && $t->starts_at <= $d && ! $t->done_at && $d >= now()->subWeek() ? $t->weight * $t->progress / 100 : 0));
            $out[] = ['label' => $d->format('d/m'), 'rencana' => round($plan / $total * 100, 1), 'realisasi' => $actual === null ? null : round($actual / $total * 100, 1)];
        }

        return $out;
    }

    /** Tagih termin: faktur sebesar nilai termin dikurangi retensi. */
    public static function billMilestone(ProjectMilestone $m): Document
    {
        return Once::run($m, function () use ($m) {
            if ($m->document_id && $m->document?->status !== 'batal') {
                throw new BizException('Termin ini sudah ditagih.');
            }
            $project = $m->project;
            if (! $project->partner_id) {
                throw new BizException('Isi dulu pelanggan proyeknya.');
            }
            if ($project->progress < $m->progress_required) {
                throw new BizException("Progres proyek baru {$project->progress}%, termin ini perlu {$m->progress_required}%.");
            }
            $value = $m->amount ?: round($project->contract_value * $m->percent / 100, 2);
            $retention = str_contains(strtolower($m->name), 'retensi') ? 0 : round($value * $project->retention_pct / 100, 2);
            $doc = DocumentService::create('faktur_jual', ['partner_id' => $project->partner_id, 'project_id' => $project->id, 'reference' => $project->code, 'discount_amount' => 0], [
                ['description' => "Termin {$m->name} - {$project->name}", 'qty' => 1, 'price' => $value - $retention, 'project_id' => $project->id, 'tax_id' => Tenant::setting('project.tax_id')],
            ]);
            if ($retention) {
                $doc->update(['notes' => 'Setelah dikurangi retensi '.$project->retention_pct.'% sebesar '.number_format($retention, 0, ',', '.')]);
                $last = $project->milestones()->firstOrCreate(['name' => 'Retensi'], ['progress_required' => 100, 'due_date' => $project->ends_at?->copy()->addMonths(6)]);
                $last->update(['amount' => $last->amount + $retention]);
            }
            $m->update(['document_id' => $doc->id, 'status' => 'ditagih']);

            return $doc;
        });
    }

    /** Tagih jam kerja yang sudah disetujui dan belum ditagih. */
    public static function billTimesheets(Project $project): Document
    {
        return Once::run($project, function () use ($project) {
            $rows = Timesheet::with('employee', 'task')->where('project_id', $project->id)->where('billable', true)->where('status', 'disetujui')->whereNull('document_id')->get();
            if ($rows->isEmpty()) {
                throw new BizException('Tidak ada jam kerja yang siap ditagih.');
            }

            return DB::transaction(function () use ($rows, $project) {
                $lines = $rows->groupBy(fn ($t) => $t->employee_id.'|'.$t->rate)->map(fn ($g) => [
                    'description' => 'Jasa '.$g->first()->employee?->name.' ('.$g->min('date')->format('d/m').' - '.$g->max('date')->format('d/m/Y').')', 'qty' => $g->sum('hours'), 'price' => $g->first()->rate, 'project_id' => $project->id,
                ])->values()->all();
                $doc = DocumentService::create('faktur_jual', ['partner_id' => $project->partner_id, 'project_id' => $project->id, 'reference' => $project->code], $lines);
                Timesheet::whereIn('id', $rows->pluck('id'))->update(['document_id' => $doc->id, 'status' => 'ditagih']);

                return $doc;
            });
        });
    }

    /** Batas waktu SLA; di luar jam kerja tidak dihitung bila diatur. */
    public static function slaDue(string $priority, ?Carbon $from = null): Carbon
    {
        $from ??= now();
        $hours = (int) Tenant::setting("sla.$priority", self::SLA_HOURS[$priority] ?? 24);
        if (! Tenant::setting('sla.work_hours_only', false)) {
            return $from->copy()->addHours($hours);
        }
        $at = $from->copy();
        $left = $hours * 60;
        while ($left > 0) {
            $open = $at->copy()->setTime(8, 0);
            $close = $at->copy()->setTime(17, 0);
            if (! HrService::workingDays($at, $at) || $at >= $close) {
                $at = $at->copy()->addDay()->setTime(8, 0);

                continue;
            }
            $at = $at->max($open);
            $use = min($left, (int) $at->diffInMinutes($close));
            $at->addMinutes($use);
            $left -= $use;
        }

        return $at;
    }

    public static function createTicket(array $data): Ticket
    {
        return Ticket::create($data + ['priority' => 'sedang', 'sla_due_at' => static::slaDue($data['priority'] ?? 'sedang')]);
    }

    /** Selesaikan servis: suku cadang keluar dari gudang dan faktur dibuat. */
    public static function finishService(ServiceOrder $order, bool $invoice = true): ?Document
    {
        return Once::run($order, function () use ($order, $invoice) {
            if ($order->status === 'selesai') {
                throw new BizException('Servis ini sudah selesai.');
            }

            return DB::transaction(function () use ($order, $invoice) {
                $doc = null;
                $lines = $order->parts()->get()->map(fn ($p) => ['product_id' => $p->product_id, 'qty' => $p->qty, 'price' => $p->price])->all();
                if ($order->fee > 0) {
                    $lines[] = ['description' => 'Jasa servis: '.$order->title, 'qty' => 1, 'price' => $order->fee];
                }
                if ($invoice && $lines) {
                    $doc = DocumentService::create('faktur_jual', ['partner_id' => $order->partner_id, 'reference' => $order->number, 'update_stock' => true], $lines);
                    DocumentService::submit($doc);
                }
                $order->update(['status' => 'selesai', 'finished_at' => now(), 'document_id' => $doc?->id]);
                $order->ticket?->update(['status' => 'selesai', 'resolved_at' => now()]);

                return $doc;
            });
        });
    }

    public static function rentalDays(Rental $r): int
    {
        return max(1, (int) $r->starts_at->diffInDays($r->ends_at) + 1);
    }

    /** Mulai sewa: cek bentrok, terima deposit, buat faktur. */
    public static function startRental(Rental $r, ?int $depositAccount = null): Document
    {
        return Once::run($r, function () use ($r, $depositAccount) {
            if ($r->status !== 'draft') {
                throw new BizException('Sewa ini sudah berjalan.');
            }
            $lines = $r->lines()->with('asset', 'product')->get();
            if ($lines->isEmpty()) {
                throw new BizException('Isi barang yang disewa.');
            }
            foreach ($lines->whereNotNull('asset_id') as $line) {
                $clash = Rental::whereKeyNot($r->id)->whereIn('status', ['berjalan', 'dipesan'])->where('starts_at', '<=', $r->ends_at->format('Y-m-d'))->where('ends_at', '>=', $r->starts_at->format('Y-m-d'))
                    ->whereHas('lines', fn ($q) => $q->where('asset_id', $line->asset_id))->first();
                if ($clash) {
                    throw new BizException("{$line->asset->name} sudah disewa di {$clash->number} pada tanggal itu.");
                }
            }

            return DB::transaction(function () use ($r, $lines, $depositAccount) {
                $days = static::rentalDays($r);
                $doc = DocumentService::create('faktur_jual', ['partner_id' => $r->partner_id, 'reference' => $r->number], $lines->map(fn ($l) => [
                    'description' => 'Sewa '.($l->asset?->name ?? $l->product?->name ?? $l->description)." $days hari", 'qty' => $l->qty * $days, 'price' => $l->rate, 'account_id' => Ledger::account('pendapatan_sewa')->id,
                ])->all());
                DocumentService::submit($doc);
                if ($r->deposit > 0) {
                    Ledger::post(['date' => now(), 'type' => 'sewa', 'partner_id' => $r->partner_id, 'description' => 'Deposit sewa '.$r->number], [[$depositAccount ?: 'kas', $r->deposit, 0], ['titipan_deposit', 0, $r->deposit]], $r);
                }
                $r->update(['status' => 'berjalan', 'document_id' => $doc->id, 'total' => $doc->total]);

                return $doc;
            });
        });
    }

    /** Barang kembali: denda terlambat dipotong dari deposit, sisanya dikembalikan. */
    public static function returnRental(Rental $r, mixed $date, float $damage = 0, ?int $accountId = null): void
    {
        Once::run($r, function () use ($r, $date, $damage, $accountId) {
            if ($r->status !== 'berjalan') {
                throw new BizException('Sewa ini belum berjalan atau sudah selesai.');
            }
            DB::transaction(function () use ($r, $date, $damage, $accountId) {
                $date = Carbon::parse($date);
                $late = max(0, (int) $r->ends_at->diffInDays($date, false));
                $penalty = round($late * $r->penalty_per_day + $damage, 2);
                $fromDeposit = min($penalty, $r->deposit);
                $cash = $accountId ?: 'kas';
                Ledger::post(['date' => $date, 'type' => 'sewa', 'partner_id' => $r->partner_id, 'description' => 'Pengembalian sewa '.$r->number], [
                    ['titipan_deposit', $r->deposit, 0], ['pendapatan_denda', 0, $fromDeposit], [$cash, 0, $r->deposit - $fromDeposit],
                ], $r);
                if ($penalty > $fromDeposit) {
                    DocumentService::submit(DocumentService::create('faktur_jual', ['partner_id' => $r->partner_id, 'reference' => $r->number, 'date' => $date], [
                        ['description' => 'Denda dan ganti rugi sewa '.$r->number, 'qty' => 1, 'price' => $penalty - $fromDeposit, 'account_id' => Ledger::account('pendapatan_denda')->id],
                    ]));
                }
                $r->update(['status' => 'selesai', 'returned_at' => $date, 'penalty' => $penalty]);
            });
        });
    }
}
