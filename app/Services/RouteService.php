<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\DeliveryRoute;
use App\Models\DeliveryStop;
use App\Models\Document;
use App\Models\Vehicle;
use App\Support\Once;
use App\Support\Rp;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun rute kirim: membagi tujuan ke kendaraan sesuai muatan, lalu mengurutkan supaya jarak terpendek dan jam buka terpenuhi.
 * Jarak dihitung garis lurus dikali faktor jalan, jadi hasilnya perkiraan dan tidak bergantung pada layanan peta mana pun.
 */
class RouteService
{
    protected const ROAD = 1.35;

    public static function speed(): float
    {
        return max(5, (float) Tenant::setting('delivery.speed', 25));
    }

    public static function service(): float
    {
        return max(0, (float) Tenant::setting('delivery.service_minutes', 10));
    }

    public static function km(array $a, array $b): float
    {
        return HrService::distance($a['lat'], $a['lng'], $b['lat'], $b['lng']) / 1000 * self::ROAD;
    }

    protected static function minutes(?string $time): ?float
    {
        return $time && preg_match('/^(\d{1,2}):(\d{2})/', $time, $m) ? $m[1] * 60 + $m[2] : null;
    }

    /** Hitung satu urutan: jarak, menit, jam tiba, keterlambatan. */
    public static function evaluate(array $depot, array $stops, float $start): array
    {
        $km = $late = 0.0;
        $now = $start;
        $at = $depot;
        $rows = [];
        foreach ($stops as $s) {
            $d = static::km($at, $s);
            $km += $d;
            $now += $d / static::speed() * 60;
            $open = static::minutes($s['open_at'] ?? null);
            $close = static::minutes($s['close_at'] ?? null);
            $now = max($now, $open ?? $now);
            $late += $close !== null ? max(0, $now - $close) : 0;
            $rows[] = ['km' => round($d, 2), 'tiba' => sprintf('%02d:%02d', intdiv((int) round($now), 60) % 24, (int) round($now) % 60)];
            $now += static::service();
            $at = $s;
        }
        $back = $stops ? static::km($at, $depot) : 0;

        return ['km' => $km + $back, 'menit' => $now + $back / static::speed() * 60 - $start, 'terlambat' => $late, 'baris' => $rows];
    }

    protected static function price(array $depot, array $stops, float $start, ?float $capacity): float
    {
        $e = static::evaluate($depot, $stops, $start);
        $over = $capacity ? max(0, array_sum(array_column($stops, 'weight')) - $capacity) : 0;

        return $e['km'] + $e['menit'] / 60 + $e['terlambat'] * 10 + max(0, $e['menit'] - 600) * 2 + $over * 1000;
    }

    /** Perbaiki urutan satu kendaraan: balik ruas (2-opt) dan pindah satu tujuan (or-opt) sampai tidak ada yang lebih pendek. */
    public static function improve(array $depot, array $stops, float $start, ?float $capacity = null): array
    {
        $stops = array_values($stops);
        $n = count($stops);
        $best = static::price($depot, $stops, $start, $capacity);
        for ($round = 0, $better = true; $better && $round < 60; $round++) {
            $better = false;
            for ($i = 0; $i < $n - 1; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $try = [...array_slice($stops, 0, $i), ...array_reverse(array_slice($stops, $i, $j - $i + 1)), ...array_slice($stops, $j + 1)];
                    if (($p = static::price($depot, $try, $start, $capacity)) < $best - 0.0001) {
                        [$stops, $best, $better] = [$try, $p, true];
                    }
                }
            }
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    $try = $stops;
                    $moved = array_splice($try, $i, 1);
                    array_splice($try, $j, 0, $moved);
                    if (($p = static::price($depot, $try, $start, $capacity)) < $best - 0.0001) {
                        [$stops, $best, $better] = [$try, $p, true];
                    }
                }
            }
        }

        return $stops;
    }

    /** Bagi tujuan ke beberapa kendaraan dengan sisipan termurah, lalu coba pindahkan antar kendaraan. */
    public static function assign(array $depot, array $stops, array $capacities, float $start): array
    {
        $routes = array_fill(0, count($capacities), []);
        // Yang terjauh ditempatkan dulu, supaya sisanya mengisi di sepanjang jalan.
        usort($stops, fn ($a, $b) => static::km($depot, $b) <=> static::km($depot, $a));
        $insert = function (array $stop) use (&$routes, $depot, $capacities, $start) {
            $best = null;
            foreach ($routes as $r => $route) {
                $base = static::price($depot, $route, $start, $capacities[$r]);
                for ($i = 0; $i <= count($route); $i++) {
                    $try = $route;
                    array_splice($try, $i, 0, [$stop]);
                    $extra = static::price($depot, $try, $start, $capacities[$r]) - $base;
                    if ($best === null || $extra < $best[0]) {
                        $best = [$extra, $r, $try];
                    }
                }
            }
            $routes[$best[1]] = $best[2];
        };
        array_map($insert, $stops);
        $total = fn () => array_sum(array_map(fn ($r) => static::price($depot, $routes[$r], $start, $capacities[$r]), array_keys($routes)));
        for ($round = 0; $round < 3; $round++) {
            foreach ($routes as $r => $route) {
                $routes[$r] = static::improve($depot, $route, $start, $capacities[$r]);
            }
            $before = $total();
            foreach ($stops as $stop) {
                $keep = $routes;
                $was = $total();
                foreach ($routes as $r => $route) {
                    $routes[$r] = array_values(array_filter($route, fn ($s) => $s['kunci'] !== $stop['kunci']));
                }
                $insert($stop);
                $total() < $was - 0.0001 || $routes = $keep;
            }
            if ($total() >= $before - 0.0001) {
                break;
            }
        }

        return $routes;
    }

    protected static function depot(?float $lat = null, ?float $lng = null): array
    {
        $lat = $lat ?: (float) Tenant::setting('hr.office.lat');
        $lng = $lng ?: (float) Tenant::setting('hr.office.lng');
        if (! $lat || ! $lng) {
            throw new BizException('Isi titik awal rute, atau lokasi kantor di Pengaturan > Perusahaan > SDM & gaji.');
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng];
    }

    /** Surat jalan yang belum masuk rute dan pelanggannya punya titik peta. */
    public static function waiting(): array
    {
        return Document::with('partner')->where('type', 'pengiriman')->where('status', 'selesai')->where('date', '>=', now()->subDays(30)->format('Y-m-d'))
            ->whereHas('partner', fn ($q) => $q->whereNotNull('lat')->whereNotNull('lng'))
            ->whereNotIn('id', DeliveryStop::whereHas('deliveryRoute')->whereNotNull('document_id')->where('status', '!=', 'gagal')->select('document_id'))
            ->latest('id')->limit(200)->get()->mapWithKeys(fn ($d) => [$d->id => $d->number.', '.$d->partner->name.($d->partner->city ? ' ('.$d->partner->city.')' : '')])->all();
    }

    public static function plan(array $data): string
    {
        $docs = Document::with('partner', 'lines.product')->whereIn('id', array_intersect(array_map('intval', $data['surat']), array_keys(static::waiting())))->get();
        $cars = Vehicle::whereIn('id', $data['kendaraan'])->orderBy('id')->get();
        if ($docs->isEmpty() || $cars->isEmpty()) {
            throw new BizException('Pilih surat jalan dan kendaraan dulu.');
        }
        $depot = static::depot();
        $stops = $docs->map(fn ($d) => ['kunci' => $d->id, 'document_id' => $d->id, 'partner_id' => $d->partner_id, 'name' => $d->partner->name, 'address' => mb_substr((string) ($d->ship_address ?: $d->partner->address), 0, 250), 'phone' => $d->partner->whatsapp ?: $d->partner->phone, 'lat' => (float) $d->partner->lat, 'lng' => (float) $d->partner->lng, 'weight' => CourierService::weight($d)])->all();
        $routes = static::assign($depot, $stops, $cars->map(fn ($c) => $c->capacity ? (float) $c->capacity : null)->all(), static::minutes($data['berangkat']) ?? 480);

        return DB::transaction(function () use ($routes, $cars, $data, $depot) {
            $n = 0;
            foreach ($routes as $i => $rows) {
                if (! $rows) {
                    continue;
                }
                $route = DeliveryRoute::create(['date' => $data['tanggal'], 'vehicle_id' => $cars[$i]->id, 'employee_id' => $cars[$i]->employee_id, 'start_lat' => $depot['lat'], 'start_lng' => $depot['lng'], 'start_time' => mb_substr($data['berangkat'], 0, 5), 'max_weight' => $cars[$i]->capacity]);
                foreach ($rows as $k => $s) {
                    $route->stops()->create(collect($s)->except('kunci')->all() + ['position' => $k + 1]);
                }
                static::refresh($route);
                $n++;
            }

            return "$n rute disusun.";
        });
    }

    /** Tulis ulang jarak dan perkiraan tiba menurut urutan sekarang. */
    public static function refresh(DeliveryRoute $r): void
    {
        $stops = $r->stops()->orderBy('position')->orderBy('id')->get();
        if ($stops->contains(fn ($s) => ! $s->lat || ! $s->lng)) {
            $r->update(['distance' => 0, 'minutes' => 0]);

            return;
        }
        $e = static::evaluate(static::depot($r->start_lat, $r->start_lng), $stops->map(fn ($s) => $s->only(['lat', 'lng', 'open_at', 'close_at']))->all(), static::minutes($r->start_time) ?? 480);
        foreach ($stops as $i => $s) {
            $s->update(['position' => $i + 1, 'distance' => $e['baris'][$i]['km'], 'eta' => $e['baris'][$i]['tiba']]);
        }
        $r->update(['distance' => round($e['km'], 2), 'minutes' => (int) round($e['menit'])]);
    }

    public static function optimize(DeliveryRoute $r): string
    {
        $stops = $r->stops()->get();
        if ($stops->isEmpty()) {
            throw new BizException('Isi dulu tujuannya.');
        }
        if ($bad = $stops->first(fn ($s) => ! $s->lat || ! $s->lng)) {
            throw new BizException("Isi titik peta untuk {$bad->name} dulu.");
        }
        static::refresh($r);
        $before = $r->distance;
        $sorted = static::improve(static::depot($r->start_lat, $r->start_lng), $stops->sortBy('position')->map(fn ($s) => $s->only(['id', 'lat', 'lng', 'open_at', 'close_at', 'weight']))->all(), static::minutes($r->start_time) ?? 480);
        foreach ($sorted as $i => $s) {
            DeliveryStop::whereKey($s['id'])->update(['position' => $i + 1]);
        }
        static::refresh($r);

        return 'Jarak '.Rp::n($before).' km menjadi '.Rp::n($r->distance).' km.';
    }

    public static function start(DeliveryRoute $r): void
    {
        if (! $r->stops()->exists()) {
            throw new BizException('Isi dulu tujuannya.');
        }
        static::refresh($r);
        $r->update(['status' => 'jalan']);
    }

    /** Laporan pengemudi dari tautan rute. */
    public static function report(DeliveryRoute $r, int $stopId, array $data): void
    {
        Once::run($r, function () use ($r, $stopId, $data) {
            if ($r->status !== 'jalan') {
                throw new BizException('Rute ini belum dimulai atau sudah selesai.');
            }
            $stop = $r->stops()->findOrFail($stopId);
            $stop->update(['status' => $data['hasil'], 'received_by' => $data['penerima'] ?? null, 'note' => $data['catatan'] ?? null, 'photo' => $data['foto'] ?? $stop->photo, 'done_at' => now()]);
            if ($stop->document_id && $data['hasil'] === 'terkirim') {
                $doc = Document::find($stop->document_id);
                $doc?->update(['meta' => array_merge($doc->meta ?? [], ['diterima' => ['oleh' => $data['penerima'] ?? null, 'waktu' => now()->format('Y-m-d H:i')]])]);
            }
            $r->stops()->where('status', 'menunggu')->exists() || $r->update(['status' => 'selesai']);
        });
    }

    public static function tidy(array $data): array
    {
        $data['start_time'] = mb_substr((string) ($data['start_time'] ?? '08:00'), 0, 5);

        return $data;
    }
}
