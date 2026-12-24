<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\EmissionEntry;
use App\Models\EmissionFactor;
use App\Models\EmissionOffset;
use App\Models\Product;
use App\Models\VehicleLog;

/** Pencatatan emisi gas rumah kaca menurut cakupan 1, 2, dan 3 (GHG Protocol), termasuk jejak karbon tiap produk. */
class CarbonService
{
    public const SCOPES = [1 => 'Cakupan 1: dibakar sendiri', 2 => 'Cakupan 2: listrik dibeli', 3 => 'Cakupan 3: rantai nilai'];

    public const CATEGORIES = [
        'bergerak' => 'Kendaraan sendiri', 'diam' => 'Genset, boiler, dan kompor', 'bocor' => 'Kebocoran pendingin', 'proses' => 'Proses produksi', 'listrik' => 'Listrik',
        'c1' => '3.1 Barang dan jasa dibeli', 'c2' => '3.2 Barang modal', 'c3' => '3.3 Energi hulu', 'c4' => '3.4 Pengiriman masuk', 'c5' => '3.5 Limbah', 'c6' => '3.6 Perjalanan dinas', 'c7' => '3.7 Karyawan pulang pergi', 'c8' => '3.8 Aset disewa',
        'c9' => '3.9 Pengiriman keluar', 'c10' => '3.10 Pengolahan produk terjual', 'c11' => '3.11 Pemakaian produk terjual', 'c12' => '3.12 Akhir masa pakai produk', 'c13' => '3.13 Aset disewakan', 'c14' => '3.14 Waralaba', 'c15' => '3.15 Investasi',
    ];

    protected const BI = 'Kalkulator Hijau Bank Indonesia 2026';

    /** Faktor jaringan listrik, operating margin gabungan (kg CO2e/kWh). */
    public const GRID = ['jamali' => ['Jawa, Madura, Bali', 0.80], 'sumatera' => ['Sumatera', 0.77], 'khatulistiwa' => ['Khatulistiwa (Kalimantan Barat)', 1.67], 'barito' => ['Barito (Kalimantan Selatan dan Tengah)', 1.20], 'mahakam' => ['Mahakam (Kalimantan Timur)', 1.12], 'sulselbar' => ['Sulawesi Selatan dan Barat', 0.73], 'sulutgo' => ['Sulawesi Utara dan Gorontalo', 0.67], 'batam' => ['Batam', 0.76], 'lombok' => ['Lombok', 1.27], 'nasional' => ['Rata-rata nasional', 0.79]];

    public static function gridNames(): array
    {
        return array_map(fn ($g) => $g[0], self::GRID);
    }

    public static function seed(string $grid = 'jamali'): int
    {
        [$area, $kwh] = self::GRID[$grid] ?? self::GRID['nasional'];
        $n = 0;
        foreach ([
            ['SOLAR48', 'Solar (CN 48)', 1, 'bergerak', 'liter', 2.673, self::BI], ['SOLAR51', 'Solar (CN 51)', 1, 'bergerak', 'liter', 2.650, self::BI], ['RON90', 'Bensin RON 90', 1, 'bergerak', 'liter', 2.309, self::BI], ['RON92', 'Bensin RON 92', 1, 'bergerak', 'liter', 2.305, self::BI], ['RON98', 'Bensin RON 98', 1, 'bergerak', 'liter', 2.310, self::BI],
            ['GENSET', 'Solar untuk genset', 1, 'diam', 'liter', 2.673, self::BI], ['LPG', 'LPG', 1, 'diam', 'kg', 3.015, self::BI], ['GAS', 'Gas bumi', 1, 'diam', 'Nm3', 2.150, self::BI], ['BATUBARA', 'Batu bara', 1, 'diam', 'kg', 1.974, self::BI],
            ['R32', 'Pendingin R-32', 1, 'bocor', 'kg', 677, 'IPCC AR5'], ['R134A', 'Pendingin R-134a', 1, 'bocor', 'kg', 1300, 'IPCC AR5'], ['R410A', 'Pendingin R-410A', 1, 'bocor', 'kg', 1924, 'IPCC AR5'],
            ['LISTRIK', 'Listrik PLN '.$area, 2, 'listrik', 'kWh', $kwh, 'Faktor emisi jaringan listrik 2019, '.self::BI],
        ] as [$code, $name, $scope, $cat, $unit, $f, $src]) {
            $n += EmissionFactor::firstOrCreate(['code' => $code], ['name' => $name, 'scope' => $scope, 'category' => $cat, 'unit' => $unit, 'factor' => $f, 'source' => $src])->wasRecentlyCreated ? 1 : 0;
        }

        return $n;
    }

    /** Faktor disalin ke catatannya, supaya perubahan faktor tidak mengubah laporan tahun lalu. */
    public static function fill(array $data): array
    {
        $f = EmissionFactor::find($data['emission_factor_id'] ?? null) ?? throw new BizException('Pilih sumber emisinya.');
        if (($data['qty'] ?? 0) < 0) {
            throw new BizException('Jumlahnya tidak boleh minus.');
        }

        return ['scope' => $f->scope, 'factor' => $f->factor, 'co2e' => round($data['qty'] * $f->factor, 4), 'user_id' => auth()->id()] + $data;
    }

    /** Ambil dari catatan BBM kendaraan sendiri. Yang sudah diambil tidak terulang. */
    public static function collect(): int
    {
        $n = 0;
        $default = EmissionFactor::where('code', 'RON90')->first();
        $done = EmissionEntry::where('source_type', VehicleLog::class)->select('source_id');
        foreach (VehicleLog::with('vehicle')->where('kind', 'bbm')->where('liters', '>', 0)->whereNotIn('id', $done)->get() as $log) {
            $f = EmissionFactor::find($log->vehicle?->emission_factor_id) ?? $default ?? throw new BizException('Isi faktor emisi dulu di Faktor emisi.');
            EmissionEntry::create(static::fill(['date' => $log->date->format('Y-m-d'), 'emission_factor_id' => $f->id, 'qty' => (float) $log->liters]) + ['source_type' => VehicleLog::class, 'source_id' => $log->id, 'description' => $log->vehicle?->plate]);
            $n++;
        }

        return $n;
    }

    /** Ringkasan satu periode dalam ton. */
    public static function summary(string $from, string $to): array
    {
        $rows = EmissionEntry::with('emissionFactor')->whereBetween('date', [$from, $to])->get();
        $scope = array_fill_keys([1, 2, 3], 0.0);
        $cat = [];
        $month = [];
        foreach ($rows as $r) {
            $t = $r->co2e / 1000;
            $scope[$r->scope] += $t;
            $k = $r->emissionFactor?->category ?? 'c1';
            $cat[$k] = ($cat[$k] ?? 0) + $t;
            $month[$r->date->format('Y-m')][$r->scope] = ($month[$r->date->format('Y-m')][$r->scope] ?? 0) + $t;
        }
        ksort($month);
        arsort($cat);
        $total = array_sum($scope);
        $offset = (float) EmissionOffset::whereBetween('retired_at', [$from, $to])->sum('tons');
        $sales = FinancialReports::income($from, $to)['jumlah']['pendapatan'];

        return ['cakupan' => $scope, 'kategori' => $cat, 'bulan' => $month, 'total' => $total, 'kredit' => $offset, 'bersih' => $total - $offset, 'intensitas' => $sales > 0 ? $total * 1000 / ($sales / 1000000) : null];
    }

    /** kg CO2e per satuan produk: bahan bertingkat ditambah listrik mesin. */
    public static function product(Product $p, array $trail = []): ?array
    {
        $bom = $p->is_manufactured && ! in_array($p->id, $trail, true) ? ProductionService::activeBom($p->id) : null;
        if (! $bom) {
            return $p->co2e === null ? null : ['total' => $p->co2e, 'bahan' => $p->co2e, 'energi' => 0.0, 'kurang' => []];
        }
        $material = $energy = 0.0;
        $missing = [];
        foreach ($bom->lines()->with('product')->get() as $l) {
            $x = $l->product ? static::product($l->product, [...$trail, $p->id]) : null;
            if (! $x) {
                $missing[] = $l->product?->name ?? '?';

                continue;
            }
            $material += $l->qty * (1 + $l->scrap_pct / 100) * $x['total'];
            array_push($missing, ...$x['kurang']);
        }
        $grid = (float) EmissionFactor::where('category', 'listrik')->where('is_active', true)->value('factor');
        foreach ($bom->operations()->with('workCenter')->get() as $o) {
            $energy += ($o->setup_minutes + $o->minutes) / 60 * (float) $o->workCenter?->kwh_per_hour * $grid;
        }
        $q = max($bom->qty, 0.0001);

        return ['total' => ($material + $energy) / $q, 'bahan' => $material / $q, 'energi' => $energy / $q, 'kurang' => array_values(array_unique($missing))];
    }
}
