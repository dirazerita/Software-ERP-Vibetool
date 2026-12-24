<?php

namespace App\Services;

use App\Models\DocumentLine;
use App\Models\MaintenanceOrder;
use App\Models\ProductionMaterial;
use App\Models\ProductionOperation;
use App\Models\ProductionOrder;
use App\Models\WorkCenter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Jadwal produksi dengan kapasitas terbatas. Setiap tahap mendapat jam mulai dan selesai pada mesin yang benar-benar kosong,
 * mengikuti jam kerja, hari libur, perawatan mesin, dan kedatangan bahan. Beberapa aturan urutan dicoba, lalu yang terbaik
 * diperbaiki dengan menukar urutan perintah.
 */
class ApsService
{
    public const RULES = ['tenggat' => 'Tenggat terdekat', 'prioritas' => 'Prioritas tertinggi', 'singkat' => 'Pekerjaan tersingkat', 'kritis' => 'Rasio kritis', 'terbaik' => 'Urutan terbaik otomatis'];

    protected array $centers = [];

    protected array $orders = [];

    protected array $blocked = [];

    protected array $workdays = [];

    protected Carbon $from;

    /** @param array<int, array{jam?: float, mesin?: int}> $whatIf perubahan percobaan per pusat kerja, tidak disimpan */
    public function __construct(?Carbon $from = null, array $whatIf = [])
    {
        $this->from = ($from ?? now())->copy()->second(0);
        foreach (WorkCenter::orderBy('code')->get() as $w) {
            $try = $whatIf[$w->id] ?? [];
            [$h, $m] = array_map('intval', explode(':', $w->shift_start ?: '08:00') + [8, 0]);
            $hours = max(1, min(24, (float) (($try['jam'] ?? '') !== '' ? ($try['jam'] ?? $w->hours_per_day) : $w->hours_per_day) ?: 8));
            $this->centers[$w->id] = ['nama' => $w->name, 'buka' => $h * 60 + $m, 'menit' => (int) round($hours * 60), 'mesin' => max(1, min(50, (int) (($try['mesin'] ?? '') ?: $w->slots)))];
        }
        foreach (MaintenanceOrder::with('machine')->whereIn('status', ['dijadwalkan', 'dikerjakan'])->whereNotNull('machine_id')->where('date', '>=', $this->from->format('Y-m-d'))->get() as $m) {
            $wc = $m->machine?->work_center_id;
            $wc && $this->blocked[$wc][$m->date->format('Y-m-d')] = ($this->blocked[$wc][$m->date->format('Y-m-d')] ?? 0) + 1;
        }
        $rows = ProductionOrder::with('product', 'document', 'productionOperations')->whereIn('status', ['direncanakan', 'berjalan'])->orderBy('id')->limit(400)->get();
        $supply = $this->supply($rows);
        foreach ($rows as $o) {
            $ops = $o->productionOperations->where('status', '!=', 'selesai')->sortBy('sequence')->filter(fn ($p) => isset($this->centers[$p->work_center_id]))
                ->map(fn ($p) => ['id' => $p->id, 'wc' => (int) $p->work_center_id, 'nama' => $p->name, 'menit' => max(1, (float) $p->planned_minutes), 'jalan' => $p->status === 'dikerjakan' ? $p->started_at : null])->values()->all();
            if (! $ops) {
                continue;
            }
            $due = $o->due_date ?? $o->document?->due_date;
            [$ready, $short] = $supply[$o->id];
            $this->orders[$o->id] = ['id' => $o->id, 'nomor' => $o->number, 'produk' => $o->product?->name, 'prioritas' => (int) $o->priority, 'tenggat' => $due?->copy()->endOfDay(), 'siap' => $ready, 'kurang' => $short, 'ops' => $ops, 'menit' => array_sum(array_column($ops, 'menit'))];
        }
    }

    /**
     * Kapan bahan tiap perintah tersedia. Stok dan pesanan pembelian dibagi berurutan menurut tenggat, jadi tidak dihitung dua kali.
     *
     * @return array<int, array{0: Carbon, 1: string[]}>
     */
    protected function supply(Collection $orders): array
    {
        $ids = $orders->pluck('id');
        $needs = ProductionMaterial::with('product')->whereIn('production_order_id', $ids)->get()->groupBy('production_order_id');
        $stock = [];
        $coming = [];
        foreach ($needs->flatten()->pluck('product')->filter()->unique('id') as $p) {
            $stock[$p->id] = (float) $p->qty_on_hand;
            $coming[$p->id] = DocumentLine::with('document')->where('product_id', $p->id)->whereColumn('qty_done', '<', 'qty')->whereHas('document', fn ($q) => $q->where('type', 'pesanan_beli')->where('status', 'terbuka'))->get()
                ->map(fn ($l) => [($l->document->due_date ?? $l->document->date)->copy()->max(now())->startOfDay()->addHours(8), ($l->qty - $l->qty_done) * $l->factor])->sortBy(fn ($x) => $x[0]->timestamp)->values()->all();
        }
        $out = [];
        foreach ($orders->sortBy(fn ($o) => [(string) ($o->due_date ?? $o->document?->due_date ?? '9999'), $o->id]) as $o) {
            $ready = ($o->planned_start ?? now())->copy()->max($this->from);
            $short = [];
            foreach ($needs[$o->id] ?? [] as $m) {
                $left = $m->qty_required - $m->qty_consumed;
                if ($m->product?->type !== 'stok' || $left <= 0.0001) {
                    continue;
                }
                $use = min($left, max(0, $stock[$m->product_id]));
                $stock[$m->product_id] -= $use;
                $left -= $use;
                foreach ($coming[$m->product_id] as $i => [$at, $qty]) {
                    if ($left <= 0.0001 || $qty <= 0) {
                        continue;
                    }
                    $use = min($left, $qty);
                    $coming[$m->product_id][$i][1] -= $use;
                    $left -= $use;
                    $ready = $ready->max($at);
                }
                $left > 0.0001 && $short[] = $m->product->name;
            }
            $out[$o->id] = [$ready, $short];
        }

        return $out;
    }

    protected function open(string $day): bool
    {
        return $this->workdays[$day] ??= (bool) HrService::workingDays($day, $day);
    }

    /** Mulai dan selesai satu pekerjaan yang terpotong di luar jam kerja. @return array{0: Carbon, 1: Carbon} */
    protected function run(Carbon $at, float $minutes, int $wc, int $slot): array
    {
        $c = $this->centers[$wc];
        $begin = null;
        $day = $at->copy()->startOfDay();
        $clock = $at->hour * 60 + $at->minute;
        // Giliran yang melewati tengah malam: pagi hari masih milik giliran kemarin.
        if ($c['buka'] + $c['menit'] > 1440 && $clock < $c['buka'] + $c['menit'] - 1440) {
            $day->subDay();
            $clock += 1440;
        }
        for ($i = 0; $i < 1500; $i++, $day->addDay(), $clock = 0) {
            $key = $day->format('Y-m-d');
            // Perawatan memakai mesin bernomor paling akhir lebih dulu.
            if (! $this->open($key) || $slot > $c['mesin'] - ($this->blocked[$wc][$key] ?? 0)) {
                continue;
            }
            $start = max($clock, $c['buka']);
            $left = $c['buka'] + $c['menit'] - $start;
            if ($left <= 0) {
                continue;
            }
            $begin ??= $day->copy()->addMinutes($start);
            if ($minutes <= $left) {
                return [$begin, $day->copy()->addMinutes((int) ceil($start + $minutes))];
            }
            $minutes -= $left;
        }

        return [$begin ?? $at->copy(), $day];
    }

    /** Jadwal lengkap untuk satu urutan perintah. */
    protected function build(array $sequence): array
    {
        $free = [];
        foreach ($this->centers as $id => $c) {
            $free[$id] = array_fill(1, $c['mesin'], $this->from);
        }
        $rows = $done = [];
        // Yang sedang dikerjakan tidak digeser; mesinnya terpakai sampai selesai.
        foreach ($this->orders as $o) {
            foreach ($o['ops'] as $op) {
                if ($op['jalan']) {
                    $slot = (int) array_search(min($free[$op['wc']]), $free[$op['wc']]);
                    $end = $this->run($op['jalan'], $op['menit'], $op['wc'], $slot)[1]->max($this->from);
                    $free[$op['wc']][$slot] = $end;
                    $rows[$op['id']] = $this->row($o, $op, $slot, $op['jalan'], $end);
                }
            }
        }
        foreach ($sequence as $id) {
            $o = $this->orders[$id];
            $ready = $o['siap'];
            foreach ($o['ops'] as $op) {
                if (isset($rows[$op['id']])) {
                    $ready = $ready->max($rows[$op['id']]['selesai']);

                    continue;
                }
                $best = null;
                foreach ($free[$op['wc']] as $slot => $at) {
                    [$a, $b] = $this->run($at->max($ready), $op['menit'], $op['wc'], $slot);
                    if (! $best || $b < $best[2]) {
                        $best = [$slot, $a, $b];
                    }
                }
                [$slot, $a, $b] = $best;
                $free[$op['wc']][$slot] = $b;
                $rows[$op['id']] = $this->row($o, $op, $slot, $a, $b);
                $ready = $b;
            }
            $done[$id] = $ready;
        }

        return ['tahap' => $rows, 'selesai' => $done];
    }

    protected function row(array $o, array $op, int $slot, Carbon $a, Carbon $b): array
    {
        return ['id' => $op['id'], 'perintah' => $o['id'], 'nomor' => $o['nomor'], 'produk' => $o['produk'], 'nama' => $op['nama'], 'wc' => $op['wc'], 'mesin' => $slot, 'mulai' => $a, 'selesai' => $b, 'menit' => $op['menit'], 'jalan' => (bool) $op['jalan']];
    }

    /** Biaya sebuah jadwal: keterlambatan ditimbang prioritas, lalu lama keseluruhan. */
    protected function score(array $plan): float
    {
        $late = 0.0;
        $end = 0.0;
        foreach ($plan['selesai'] as $id => $at) {
            $due = $this->orders[$id]['tenggat'];
            $due && $at > $due && $late += $due->diffInMinutes($at) * (5 - min(4, max(1, $this->orders[$id]['prioritas'])));
            $end = max($end, $this->from->diffInMinutes($at));
        }

        return $late + $end / 100;
    }

    protected function order(string $rule): array
    {
        $far = $this->from->copy()->addYears(5);
        $rows = $this->orders;
        uasort($rows, fn ($a, $b) => match ($rule) {
            'prioritas' => [$a['prioritas'], ($a['tenggat'] ?? $far)->timestamp, $a['id']] <=> [$b['prioritas'], ($b['tenggat'] ?? $far)->timestamp, $b['id']],
            'singkat' => [$a['menit'], $a['id']] <=> [$b['menit'], $b['id']],
            'kritis' => [$this->from->diffInMinutes($a['tenggat'] ?? $far, false) / $a['menit'], $a['id']] <=> [$this->from->diffInMinutes($b['tenggat'] ?? $far, false) / $b['menit'], $b['id']],
            default => [($a['tenggat'] ?? $far)->timestamp, $a['prioritas'], $a['id']] <=> [($b['tenggat'] ?? $far)->timestamp, $b['prioritas'], $b['id']],
        });

        return array_keys($rows);
    }

    /** @return array{tahap: array, perintah: array, angka: array, aturan: string} */
    public function plan(string $rule = 'terbaik'): array
    {
        if (! $this->orders) {
            return ['tahap' => [], 'perintah' => [], 'angka' => ['telat' => 0, 'jam_telat' => 0, 'selesai' => null, 'pakai' => []], 'aturan' => $rule];
        }
        if ($rule !== 'terbaik') {
            return $this->report($this->build($this->order($rule)), $rule);
        }
        $best = null;
        foreach (array_keys(array_slice(self::RULES, 0, 4)) as $r) {
            $seq = $this->order($r);
            $score = $this->score($plan = $this->build($seq));
            if (! $best || $score < $best[0]) {
                $best = [$score, $seq, $plan];
            }
        }
        // Tukar dan geser urutan selama masih membaik; batas waktu menjaga halaman tetap cepat di hosting biasa.
        $until = microtime(true) + 2.5;
        $n = count($best[1]);
        for ($better = true; $better && microtime(true) < $until;) {
            $better = false;
            for ($i = 0; $i < $n && microtime(true) < $until; $i++) {
                for ($j = 0; $j < $n && microtime(true) < $until; $j++) {
                    if ($i === $j) {
                        continue;
                    }
                    $seq = $best[1];
                    $moved = array_splice($seq, $i, 1);
                    array_splice($seq, $j, 0, $moved);
                    $score = $this->score($plan = $this->build($seq));
                    if ($score < $best[0] - 0.001) {
                        $best = [$score, $seq, $plan];
                        $better = true;
                    }
                }
            }
        }

        return $this->report($best[2], $rule);
    }

    protected function report(array $plan, string $rule): array
    {
        $orders = [];
        $late = $hours = 0;
        foreach ($plan['selesai'] as $id => $end) {
            $o = $this->orders[$id];
            $over = $o['tenggat'] && $end > $o['tenggat'] ? round($o['tenggat']->diffInMinutes($end) / 60, 1) : 0;
            $late += $over > 0 ? 1 : 0;
            $hours += $over;
            $orders[] = ['id' => $id, 'nomor' => $o['nomor'], 'produk' => $o['produk'], 'tenggat' => $o['tenggat'], 'selesai' => $end, 'telat' => $over, 'kurang' => $o['kurang'], 'mulai' => collect($plan['tahap'])->where('perintah', $id)->min('mulai')];
        }
        $end = collect($plan['selesai'])->max();
        $use = [];
        foreach ($this->centers as $id => $c) {
            $rows = collect($plan['tahap'])->where('wc', $id);
            $last = $rows->max('selesai');
            $days = 0;
            for ($d = $this->from->copy()->startOfDay(); $last && $d <= $last; $d->addDay()) {
                $days += $this->open($d->format('Y-m-d')) ? 1 : 0;
            }
            $use[$id] = ['nama' => $c['nama'], 'mesin' => $c['mesin'], 'persen' => $days ? min(100, round($rows->sum('menit') / ($days * $c['menit'] * $c['mesin']) * 100)) : 0];
        }

        return ['tahap' => array_values($plan['tahap']), 'perintah' => $orders, 'angka' => ['telat' => $late, 'jam_telat' => round($hours, 1), 'selesai' => $end, 'pakai' => $use], 'aturan' => $rule];
    }

    /** Simpan jadwal ke perintah produksi. */
    public static function apply(string $rule): int
    {
        $plan = (new self)->plan($rule);

        return DB::transaction(function () use ($plan) {
            foreach ($plan['tahap'] as $t) {
                $t['jalan'] || ProductionOperation::whereKey($t['id'])->where('status', 'antre')->update(['starts_at' => $t['mulai'], 'ends_at' => $t['selesai'], 'slot' => $t['mesin'], 'scheduled_date' => $t['mulai']->format('Y-m-d')]);
            }
            foreach ($plan['perintah'] as $o) {
                ProductionOrder::whereKey($o['id'])->first()?->update(['planned_end' => $o['selesai']->format('Y-m-d')]);
            }

            return count($plan['perintah']);
        });
    }
}
