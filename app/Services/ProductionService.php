<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Bom;
use App\Models\EngineeringChange;
use App\Models\Machine;
use App\Models\MaintenanceOrder;
use App\Models\MrpSuggestion;
use App\Models\Product;
use App\Models\ProductionOperation;
use App\Models\ProductionOrder;
use App\Models\QualityCheck;
use App\Models\QualityPlan;
use App\Models\Warehouse;
use App\Models\WorkCenter;
use App\Support\Once;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ProductionService
{
    public static function activeBom(int $productId): ?Bom
    {
        return Bom::where('product_id', $productId)->where('is_active', true)->orderByDesc('version')->first();
    }

    /** Biaya standar satu BOM: bahan (bertingkat), tenaga, overhead, subkontrak, dikurangi produk samping. */
    public static function cost(Bom $bom, array $trail = []): array
    {
        if (in_array($bom->product_id, $trail, true)) {
            throw new BizException('BOM melingkar: '.$bom->product?->name.' memakai dirinya sendiri.');
        }
        $trail[] = $bom->product_id;
        $material = 0.0;
        foreach ($bom->lines()->with('product')->get() as $line) {
            $child = $line->product?->is_manufactured ? static::activeBom($line->product_id) : null;
            $unit = $child ? static::cost($child, $trail)['per_unit'] : (float) $line->product?->cost;
            $material += $line->qty * (1 + $line->scrap_pct / 100) * $unit;
        }
        $labor = $overhead = 0.0;
        foreach ($bom->operations()->with('workCenter')->get() as $op) {
            $hours = static::minutes($op->setup_minutes, $op->minutes, $bom->qty, $bom->qty, $op->workCenter) / 60;
            $labor += $hours * (float) $op->workCenter?->cost_per_hour;
            $overhead += $hours * (float) $op->workCenter?->overhead_per_hour;
        }
        $total = $material + $labor + $overhead + $bom->subcontract_cost;

        return ['bahan' => round($material, 2), 'tenaga' => round($labor, 2), 'overhead' => round($overhead, 2), 'subkontrak' => (float) $bom->subcontract_cost, 'total' => round($total, 2),
            'per_unit' => round($total * (1 - min(100, $bom->outputs()->sum('cost_share')) / 100) / max($bom->qty, 0.0001), 6)];
    }

    protected static function minutes(float $setup, float $run, float $qty, float $bomQty, ?WorkCenter $wc): float
    {
        return ($setup + $run * $qty / max($bomQty, 0.0001)) / (max(1, (float) ($wc->efficiency ?? 100)) / 100);
    }

    /** Isi kebutuhan bahan dan operasi dari BOM. */
    public static function explode(ProductionOrder $order): ProductionOrder
    {
        if (! in_array($order->status, ['draft', 'direncanakan'], true)) {
            throw new BizException('Perintah produksi sudah berjalan.');
        }
        $bom = $order->bom ?? static::activeBom($order->product_id) ?? throw new BizException("{$order->product?->name} belum punya BOM aktif.");
        DB::transaction(function () use ($order, $bom) {
            $ratio = $order->qty / max($bom->qty, 0.0001);
            $order->productionMaterials()->delete();
            $order->productionOperations()->delete();
            foreach ($bom->lines as $line) {
                $order->productionMaterials()->create(['product_id' => $line->product_id, 'qty_required' => round($line->qty * (1 + $line->scrap_pct / 100) * $ratio, 4)]);
            }
            foreach ($bom->operations()->with('workCenter')->orderBy('sequence')->get() as $op) {
                $order->productionOperations()->create(['work_center_id' => $op->work_center_id, 'name' => $op->name, 'sequence' => $op->sequence,
                    'planned_minutes' => round(static::minutes($op->setup_minutes, $op->minutes, $order->qty, $bom->qty, $op->workCenter), 2)]);
            }
            $order->update(['bom_id' => $bom->id, 'kind' => $bom->kind, 'vendor_id' => $order->vendor_id ?: $bom->vendor_id, 'status' => 'direncanakan',
                'warehouse_id' => $order->warehouse_id ?: StockService::defaultWarehouse(), 'output_warehouse_id' => $order->output_warehouse_id ?: ($order->warehouse_id ?: StockService::defaultWarehouse())]);
            static::schedule($order);
        });

        return $order->refresh();
    }

    public static function create(array $attrs): ProductionOrder
    {
        return DB::transaction(fn () => static::explode(ProductionOrder::create($attrs + ['status' => 'draft', 'planned_start' => now()])));
    }

    /** Jadwalkan operasi maju dari tanggal mulai dengan kapasitas tiap pusat kerja. */
    public static function schedule(ProductionOrder $order): void
    {
        $day = Carbon::parse($order->planned_start ?? now())->startOfDay();
        foreach ($order->productionOperations()->with('workCenter')->orderBy('sequence')->get() as $op) {
            $capacity = max(60, ($op->workCenter->hours_per_day ?? 8) * 60);
            for ($i = 0; $i < 365; $i++) {
                if (HrService::workingDays($day, $day)) {
                    $load = ProductionOperation::where('work_center_id', $op->work_center_id)->where('scheduled_date', $day->format('Y-m-d'))->whereKeyNot($op->id)
                        ->whereHas('productionOrder', fn ($q) => $q->whereIn('status', ['direncanakan', 'berjalan']))->sum('planned_minutes');
                    if ($load + $op->planned_minutes <= $capacity || $load == 0) {
                        break;
                    }
                }
                $day->addDay();
            }
            $op->update(['scheduled_date' => $day]);
            // Operasi yang lebih panjang dari sehari menggeser operasi berikutnya.
            $day->addDays((int) floor($op->planned_minutes / $capacity));
        }
        $order->update(['planned_end' => $day]);
    }

    public static function start(ProductionOrder $order): void
    {
        Once::run($order, function () use ($order) {
            if ($order->status !== 'direncanakan') {
                throw new BizException('Rencanakan dulu perintah ini.');
            }
            $order->update(['status' => 'berjalan', 'started_at' => now()]);
        });
    }

    /** Bahan yang kurang untuk menyelesaikan perintah ini. */
    public static function shortages(ProductionOrder $order): array
    {
        $out = [];
        foreach ($order->productionMaterials()->with('product')->get() as $m) {
            $need = $m->qty_required - $m->qty_consumed;
            $have = StockService::onHand($m->product_id, $order->warehouse_id);
            if ($m->product?->type === 'stok' && $need > $have + 0.0001) {
                $out[] = ['produk' => $m->product->name, 'perlu' => $need, 'ada' => $have, 'kurang' => $need - $have];
            }
        }

        return $out;
    }

    /** Catat hasil (boleh bertahap): bahan dipakai, biaya masuk ke barang jadi. */
    public static function finish(ProductionOrder $order, float $good, float $scrap = 0, ?string $lot = null, ?string $expired = null, mixed $date = null, bool $close = false): void
    {
        Once::run($order, function () use ($order, $good, $scrap, $lot, $expired, $date, $close) {
            if ($order->status !== 'berjalan') {
                throw new BizException('Mulai dulu produksinya.');
            }
            if ($good < 0 || $scrap < 0 || $good + $scrap <= 0) {
                throw new BizException('Isi jumlah hasil.');
            }
            $date ??= now();
            DB::transaction(function () use ($order, $good, $scrap, $lot, $expired, $date, $close) {
                $order = ProductionOrder::lockForUpdate()->with('product.category', 'bom')->findOrFail($order->id);
                $portion = ($good + $scrap) / max($order->qty, 0.0001);
                $journal = [];
                $material = 0.0;
                foreach ($order->productionMaterials()->with('product.category')->get() as $m) {
                    $qty = round($m->qty_required * $portion, 4);
                    if ($m->product?->type !== 'stok' || $qty <= 0) {
                        continue;
                    }
                    $cost = StockService::out($m->product, $order->warehouse_id, $qty, ['date' => $date, 'source' => $order, 'kind' => 'produksi_pakai', 'description' => $order->number]);
                    $m->update(['qty_consumed' => $m->qty_consumed + $qty, 'cost' => $m->cost + $cost]);
                    $material += $cost;
                    $journal[] = [StockService::inventoryAccount($m->product), 0, $cost];
                }
                $labor = $overhead = 0.0;
                foreach ($order->productionOperations()->with('workCenter')->get() as $op) {
                    // Pakai menit aktual bila operator mengisinya, selain itu menit rencana.
                    $minutes = $op->actual_minutes > 0 ? $op->actual_minutes * ($good + $scrap) / max(0.0001, $order->qty) : $op->planned_minutes * $portion;
                    $labor += $minutes / 60 * (float) $op->workCenter?->cost_per_hour;
                    $overhead += $minutes / 60 * (float) $op->workCenter?->overhead_per_hour;
                }
                $labor = round($labor, 2);
                $overhead = round($overhead, 2);
                $sub = round((float) ($order->bom->subcontract_cost ?? 0) / max($order->bom->qty ?? 1, 0.0001) * ($good + $scrap), 2);
                $total = round($material + $labor + $overhead + $sub, 2);
                $journal[] = ['tenaga_dibebankan', 0, $labor];
                $journal[] = ['overhead_dibebankan', 0, $overhead];
                $journal[] = ['barang_belum_ditagih', 0, $sub, ['partner_id' => $order->vendor_id]];

                $left = $total;
                foreach ($order->bom?->outputs()->with('product.category')->get() ?? [] as $by) {
                    $qty = round($by->qty / max($order->bom->qty, 0.0001) * $good, 4);
                    $value = round($total * $by->cost_share / 100, 2);
                    if ($by->product?->type === 'stok' && $qty > 0) {
                        StockService::in($by->product, $order->output_warehouse_id, $qty, $value / $qty, ['date' => $date, 'source' => $order, 'kind' => 'produksi_hasil', 'description' => 'Produk samping '.$order->number, 'lot_number' => $order->number]);
                        $journal[] = [StockService::inventoryAccount($by->product), $value, 0];
                        $left -= $value;
                    }
                }
                if ($good > 0) {
                    StockService::in($order->product, $order->output_warehouse_id, $good, $left / $good, ['date' => $date, 'source' => $order, 'kind' => 'produksi_hasil', 'description' => $order->number, 'lot_number' => $lot ?: $order->lot_number, 'expired_at' => $expired]);
                    $journal[] = [StockService::inventoryAccount($order->product), $left, 0];
                } else {
                    $journal[] = ['hpp', $left, 0, ['description' => 'Produk gagal '.$order->number]];
                }
                $posted = Ledger::post(['date' => $date, 'type' => 'produksi', 'description' => 'Hasil produksi '.$order->number.' '.$order->product->name], $journal, $order);
                $order->qty_produced += $good;
                $order->qty_scrap += $scrap;
                $order->material_cost += $material;
                $order->labor_cost += $labor;
                $order->overhead_cost += $overhead;
                $order->subcontract_cost += $sub;
                $order->journal_id = $posted?->id;
                $cost = $order->material_cost + $order->labor_cost + $order->overhead_cost + $order->subcontract_cost;
                $order->unit_cost = $order->qty_produced > 0 ? round($cost / $order->qty_produced, 6) : 0;
                if ($close || $order->qty_produced + $order->qty_scrap >= $order->qty - 0.0001) {
                    $order->status = 'selesai';
                    $order->finished_at = now();
                    $order->productionOperations()->where('status', '!=', 'selesai')->update(['status' => 'selesai', 'finished_at' => now()]);
                }
                $order->save();
                if ($good > 0 && $order->product->qc_required) {
                    $plan = QualityPlan::where('stage', 'akhir')->where('is_active', true)->where(fn ($q) => $q->where('product_id', $order->product_id)->orWhereNull('product_id'))->orderByDesc('product_id')->first();
                    QualityCheck::create(['stage' => 'akhir', 'product_id' => $order->product_id, 'quality_plan_id' => $plan?->id, 'qty' => $good, 'lot_number' => $lot,
                        'source_type' => ProductionOrder::class, 'source_id' => $order->id, 'results' => collect($plan->parameters ?? [])->map(fn ($p) => $p + ['hasil' => null])->all()]);
                }
            });
        });
    }

    /** Selesaikan pemeriksaan mutu; yang gagal bisa dipindah ke gudang reject. */
    public static function decideQuality(QualityCheck $check, float $fail, ?string $disposition): void
    {
        Once::run($check, function () use ($check, $fail, $disposition) {
            if ($check->status !== 'menunggu') {
                throw new BizException('Pemeriksaan ini sudah selesai.');
            }
            DB::transaction(function () use ($check, $fail, $disposition) {
                $fail = min(max(0, $fail), $check->qty);
                $check->update(['qty_fail' => $fail, 'qty_pass' => $check->qty - $fail, 'status' => $fail > 0 ? ($fail >= $check->qty ? 'gagal' : 'sebagian') : 'lulus', 'disposition' => $fail > 0 ? $disposition : null, 'checked_at' => now()]);
                if ($fail > 0 && $disposition === 'reject') {
                    $reject = Warehouse::where('kind', 'reject')->value('id') ?? throw new BizException('Belum ada gudang jenis reject.');
                    $from = $check->source?->output_warehouse_id ?? $check->source?->warehouse_id;
                    StockService::transfer($check->product, $from, $reject, $fail, ['source' => $check, 'kind' => 'mutu', 'lot_number' => $check->lot_number, 'description' => 'Gagal mutu '.$check->number]);
                }
            });
        });
    }

    /** MRP: hitung kebutuhan bertingkat, lalu usulkan beli atau produksi. */
    public static function mrp(bool $withForecast = false): int
    {
        $company = Tenant::id();
        MrpSuggestion::where('status', 'usulan')->delete();
        $demand = [];
        $dates = [];
        $why = [];
        $add = function (int $product, float $qty, ?string $date, string $reason) use (&$demand, &$dates, &$why) {
            $demand[$product] = ($demand[$product] ?? 0) + $qty;
            $date = $date ? substr($date, 0, 10) : now()->addDays(7)->format('Y-m-d');
            $dates[$product] = isset($dates[$product]) ? min($dates[$product], $date) : $date;
            $why[$product][$reason] = ($why[$product][$reason] ?? 0) + $qty;
        };
        $orders = DB::table('document_lines as l')->join('documents as d', 'd.id', '=', 'l.document_id')
            ->where('d.company_id', $company)->where('d.type', 'pesanan_jual')->where('d.status', 'terbuka')->whereNotNull('l.product_id')
            ->selectRaw('l.product_id, l.qty, l.qty_done, l.factor, d.due_date, d.date, d.number')->get();
        foreach ($orders as $o) {
            $left = ($o->qty - $o->qty_done) * $o->factor;
            $left > 0 && $add($o->product_id, $left, $o->due_date ?? $o->date, 'pesanan '.$o->number);
        }
        $materials = DB::table('production_materials as m')->join('production_orders as p', 'p.id', '=', 'm.production_order_id')
            ->where('p.company_id', $company)->whereIn('p.status', ['direncanakan', 'berjalan'])->selectRaw('m.product_id, m.qty_required, m.qty_consumed, p.planned_start, p.number')->get();
        foreach ($materials as $m) {
            $left = $m->qty_required - $m->qty_consumed;
            $left > 0 && $add($m->product_id, $left, $m->planned_start, 'produksi '.$m->number);
        }
        foreach (Product::where('is_active', true)->where('type', 'stok')->get() as $p) {
            if ($p->min_stock > 0) {
                $add($p->id, (float) $p->min_stock, now()->addDays((int) $p->lead_days)->format('Y-m-d'), 'stok minimum');
            }
            if ($withForecast && $p->is_sold) {
                $next = ForecastService::product($p, 1)['ramalan'][0] ?? 0;
                $next > 0 && $add($p->id, $next, now()->addMonth()->format('Y-m-d'), 'ramalan bulan depan');
            }
        }

        // Paket dijual dari isinya.
        foreach (Product::whereIn('id', array_keys($demand))->where('type', 'paket')->with('kits')->get() as $kit) {
            foreach ($kit->kits as $c) {
                $add($c->component_id, $demand[$kit->id] * $c->qty, $dates[$kit->id], 'isi paket '.$kit->sku);
            }
            unset($demand[$kit->id]);
        }

        $levels = static::levels();
        $count = 0;
        $done = [];
        while ($open = array_diff(array_keys($demand), $done)) {
            usort($open, fn ($a, $b) => ($levels[$a] ?? 0) <=> ($levels[$b] ?? 0));
            $id = $open[0];
            $done[] = $id;
            $product = Product::find($id);
            if (! $product || $product->type !== 'stok') {
                continue;
            }
            $net = round($demand[$id] - StockService::onHand($id) - StockService::incoming($id), 4);
            if ($net <= 0) {
                continue;
            }
            $qty = max($net, (float) $product->reorder_qty);
            $bom = $product->is_manufactured ? static::activeBom($id) : null;
            $need = $dates[$id];
            $order = Carbon::parse($need)->subDays((int) $product->lead_days);
            MrpSuggestion::create([
                'product_id' => $id, 'kind' => $bom ? 'produksi' : 'beli', 'qty' => $qty, 'need_date' => $need, 'order_date' => $order,
                'reason' => collect($why[$id])->map(fn ($q, $k) => $k.' ('.rtrim(rtrim(number_format($q, 2, ',', '.'), '0'), ',').')')->implode(', '),
            ]);
            $count++;
            foreach ($bom?->lines ?? [] as $line) {
                $add($line->product_id, $qty / max($bom->qty, 0.0001) * $line->qty * (1 + $line->scrap_pct / 100), $order->format('Y-m-d'), 'bahan '.$product->sku);
            }
        }

        return $count;
    }

    /** Kedalaman tiap produk di pohon BOM (0 = barang jadi). */
    protected static function levels(): array
    {
        $tree = DB::table('boms as b')->join('bom_lines as l', 'l.bom_id', '=', 'b.id')->where('b.company_id', Tenant::id())->where('b.is_active', true)
            ->select('b.product_id as parent', 'l.product_id as child')->get()->groupBy('parent');
        $levels = [];
        $walk = function (int $id, int $depth) use (&$walk, &$levels, $tree) {
            if ($depth > 30) {
                throw new BizException('BOM melingkar ditemukan. Periksa susunan bahan.');
            }
            if (($levels[$id] ?? -1) >= $depth) {
                return;
            }
            $levels[$id] = $depth;
            foreach ($tree->get($id, []) as $edge) {
                $walk($edge->child, $depth + 1);
            }
        };
        foreach ($tree->keys() as $parent) {
            $walk($parent, 0);
        }

        return $levels;
    }

    /** Jadikan usulan MRP sebagai permintaan beli atau perintah produksi. */
    public static function accept(iterable $suggestions): array
    {
        return DB::transaction(function () use ($suggestions) {
            $buy = [];
            $made = 0;
            foreach ($suggestions as $s) {
                if ($s->status !== 'usulan') {
                    continue;
                }
                if ($s->kind === 'produksi') {
                    $order = static::create(['product_id' => $s->product_id, 'qty' => $s->qty, 'planned_start' => max($s->order_date->format('Y-m-d'), now()->format('Y-m-d'))]);
                    $s->update(['status' => 'dipakai', 'reference' => $order->number]);
                    $made++;
                } else {
                    $buy[] = $s;
                }
            }
            $pr = null;
            if ($buy) {
                $pr = DocumentService::create('permintaan_beli', ['notes' => 'Dari perencanaan kebutuhan (MRP)', 'due_date' => collect($buy)->min('need_date')],
                    array_map(fn ($s) => ['product_id' => $s->product_id, 'qty' => $s->qty], $buy));
                foreach ($buy as $s) {
                    $s->update(['status' => 'dipakai', 'reference' => $pr->number]);
                }
            }

            return ['produksi' => $made, 'permintaan' => $pr];
        });
    }

    /** Salin BOM menjadi versi baru yang belum aktif, sesuai perubahan rekayasa. */
    public static function applyChange(EngineeringChange $change): Bom
    {
        if ($change->status !== 'disetujui') {
            throw new BizException('Perubahan rekayasa harus disetujui dulu.');
        }

        return DB::transaction(function () use ($change) {
            $old = $change->bom()->with('lines', 'operations', 'outputs')->first();
            $new = $old->replicate(['code', 'is_active', 'version']);
            $new->fill(['version' => Bom::where('product_id', $old->product_id)->max('version') + 1, 'is_active' => true, 'code' => $old->code, 'notes' => 'Dari '.$change->number.': '.$change->title])->save();
            foreach (['lines', 'operations', 'outputs'] as $rel) {
                foreach ($old->{$rel} as $row) {
                    $new->{$rel}()->create(collect($row->getAttributes())->except(['id', 'bom_id', 'created_at', 'updated_at'])->all());
                }
            }
            foreach ($change->changes ?? [] as $c) {
                $line = $new->lines()->where('product_id', $c['product_id'] ?? 0)->first();
                match ($c['aksi'] ?? '') {
                    'hapus' => $line?->delete(),
                    'ganti' => $line?->update(['product_id' => $c['pengganti_id'] ?? $line->product_id, 'qty' => $c['qty'] ?? $line->qty]),
                    'tambah' => $new->lines()->create(['product_id' => $c['product_id'], 'qty' => $c['qty'] ?? 1]),
                    default => $line?->update(['qty' => $c['qty'] ?? $line->qty]),
                };
            }
            $old->update(['is_active' => false]);
            $change->update(['status' => 'diterapkan', 'new_bom_id' => $new->id, 'applied_at' => now()]);

            return $new;
        });
    }

    /** Buat perawatan preventif untuk mesin yang sudah waktunya. */
    public static function planMaintenance(): int
    {
        $count = 0;
        foreach (Machine::where('status', 'aktif')->whereNotNull('next_service_at')->where('next_service_at', '<=', now()->addDays(7)->format('Y-m-d'))->get() as $machine) {
            if (MaintenanceOrder::where('machine_id', $machine->id)->whereIn('status', ['dijadwalkan', 'dikerjakan'])->where('kind', 'preventif')->exists()) {
                continue;
            }
            MaintenanceOrder::create(['machine_id' => $machine->id, 'kind' => 'preventif', 'date' => $machine->next_service_at, 'description' => 'Perawatan berkala '.$machine->name]);
            $count++;
        }

        return $count;
    }

    public static function finishMaintenance(MaintenanceOrder $order, float $cost, int $downtime, ?int $accountId): void
    {
        if ($order->status === 'selesai') {
            throw new BizException('Perawatan ini sudah selesai.');
        }
        DB::transaction(function () use ($order, $cost, $downtime, $accountId) {
            if ($cost > 0) {
                Ledger::post(['date' => now(), 'type' => 'perawatan', 'description' => 'Perawatan '.$order->number], [[$order->vehicle_id ? 'beban_armada' : 'beban_perawatan', $cost, 0], [$accountId ?: 'kas', 0, $cost]], $order);
            }
            $order->update(['status' => 'selesai', 'cost' => $cost, 'downtime_minutes' => $downtime, 'finished_at' => now()]);
            if ($m = $order->machine) {
                $m->update(['last_service_at' => now(), 'next_service_at' => now()->addDays((int) $m->interval_days), 'status' => 'aktif']);
            }
        });
    }

    /** OEE per pusat kerja: ketersediaan x kinerja x mutu. */
    public static function oee(string $from, string $to): array
    {
        return WorkCenter::orderBy('code')->get()->map(function ($wc) use ($from, $to) {
            $s = ProductionOperation::where('work_center_id', $wc->id)->where('status', 'selesai')->where('actual_minutes', '>', 0)
                ->whereBetween('finished_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->selectRaw('COALESCE(SUM(planned_minutes),0) p, COALESCE(SUM(actual_minutes),0) a, COALESCE(SUM(downtime_minutes),0) d, COALESCE(SUM(qty_good),0) g, COALESCE(SUM(qty_reject),0) r')->toBase()->first();
            $availability = $s->a + $s->d > 0 ? $s->a / ($s->a + $s->d) : 0;
            $performance = $s->a > 0 ? min(1, $s->p / $s->a) : 0;
            $quality = $s->g + $s->r > 0 ? $s->g / ($s->g + $s->r) : ($s->a > 0 ? 1 : 0);

            return ['nama' => $wc->name, 'ketersediaan' => round($availability * 100, 1), 'kinerja' => round($performance * 100, 1), 'mutu' => round($quality * 100, 1), 'oee' => round($availability * $performance * $quality * 100, 1), 'menit' => (float) $s->a];
        })->all();
    }
}
