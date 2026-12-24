<?php

namespace App\Services;

use App\Models\IotAlert;
use App\Models\IotDevice;
use App\Models\IotReading;
use App\Models\MaintenanceOrder;
use App\Models\ProductionOperation;
use App\Models\Role;
use App\Support\Rp;
use App\Support\Tenant;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;

/** Data dari mesin, sensor, pembaca RFID, dan timbangan. Alat mengirim lewat HTTPS dengan kuncinya sendiri. */
class IotService
{
    public const KINDS = ['mesin' => 'Mesin', 'sensor' => 'Sensor', 'rfid' => 'Pembaca RFID', 'timbangan' => 'Timbangan'];

    public static function device(string $token): ?IotDevice
    {
        return strlen($token) < 20 ? null : IotDevice::withoutGlobalScopes()->with('company')->where('token', $token)->where('is_active', true)->first();
    }

    /**
     * Bentuk kiriman: {"data": {"suhu": 71.2, "status": "jalan", "hitung": 3}}, {"epc": ["E280..."]}, {"berat": 12.4, "stabil": true},
     * atau {"baris": "ST,GS,+0012.40kg"} untuk timbangan yang diteruskan apa adanya.
     */
    public static function ingest(IotDevice $d, array $in): array
    {
        $out = ['diterima' => 0, 'peringatan' => 0];
        $state = $d->state ?? [];
        $time = now();
        if (isset($in['baris']) && is_string($in['baris']) && $w = static::weight($in['baris'])) {
            $in += $w;
        }
        if (isset($in['berat']) && is_numeric($in['berat'])) {
            $in['data'] = ['berat' => (float) $in['berat']] + (array) ($in['data'] ?? []);
            $state['stabil'] = (bool) ($in['stabil'] ?? true);
            $state['satuan'] = in_array($in['satuan'] ?? 'kg', ['kg', 'g', 'ton'], true) ? ($in['satuan'] ?? 'kg') : 'kg';
        }
        foreach (array_slice((array) ($in['data'] ?? []), 0, 40, true) as $key => $value) {
            $key = Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9_ ]/', '', (string) $key)), 40, '');
            if ($key === '' || is_array($value)) {
                continue;
            }
            if ($key === 'status') {
                static::running($d, $state, (string) $value, $time);
            } elseif (is_numeric($value)) {
                $value = max(-1e12, min(1e12, (float) $value));
                $key === 'hitung' ? static::count($d, $state, $value) : $state[$key] = $value;
                // Timbangan mengirim terus menerus, jadi cukup nilai terakhirnya yang disimpan.
                $d->kind === 'timbangan' || IotReading::create(['iot_device_id' => $d->id, 'metric' => $key, 'value' => $value, 'at' => $time]);
                $out['peringatan'] += static::watch($d, $key, $value);
            } else {
                $state[$key] = Str::limit((string) $value, 60, '');
            }
            $out['diterima']++;
        }
        $d->state = $state;
        $d->last_seen_at = $time;
        IotDevice::withoutEvents(fn () => $d->save());
        if (! empty($in['epc'])) {
            $out = array_merge($out, RfidService::read($d, (array) $in['epc']));
        }

        return $out;
    }

    /** Baca satu baris keluaran timbangan digital yang umum, misalnya "ST,GS,+0012.34kg" atau "US,NT,-  3.5 g". */
    public static function weight(string $line): ?array
    {
        if (! preg_match('/([+-]?)\s*(\d+(?:[.,]\d+)?)\s*(kg|ton|g|t)\b/i', $line, $m)) {
            return null;
        }
        $unit = strtolower($m[3]);

        return ['berat' => (float) ($m[1].str_replace(',', '.', $m[2])), 'satuan' => $unit === 't' ? 'ton' : $unit, 'stabil' => ! preg_match('/^\s*(US|OL)\b/i', $line)];
    }

    protected static function operation(IotDevice $d): ?ProductionOperation
    {
        $wc = $d->work_center_id ?: $d->machine?->work_center_id;

        return $wc ? ProductionOperation::where('work_center_id', $wc)->where('status', 'dikerjakan')->whereHas('productionOrder')->latest('started_at')->first() : null;
    }

    /** Mesin berhenti dan jalan lagi: lamanya masuk ke waktu henti tahap yang sedang dikerjakan. */
    protected static function running(IotDevice $d, array &$state, string $value, Carbon $time): void
    {
        $on = in_array(strtolower($value), ['jalan', 'run', 'running', 'on', '1'], true);
        if (! $on && empty($state['henti_sejak'])) {
            $state['henti_sejak'] = $time->toDateTimeString();
        } elseif ($on && ! empty($state['henti_sejak'])) {
            $minutes = round(Carbon::parse($state['henti_sejak'])->diffInSeconds($time) / 60, 1);
            unset($state['henti_sejak']);
            $op = static::operation($d);
            $op?->update(['downtime_minutes' => $op->downtime_minutes + $minutes]);
        }
        $state['status'] = $on ? 'jalan' : 'henti';
    }

    /** Penghitung hasil: angka tambahan sejak kiriman terakhir. */
    protected static function count(IotDevice $d, array &$state, float $value): void
    {
        if ($value <= 0) {
            return;
        }
        $state['hitung_hari'] = ($state['tanggal'] ?? null) === now()->format('Y-m-d') ? ($state['hitung_hari'] ?? 0) + $value : $value;
        $state['tanggal'] = now()->format('Y-m-d');
        $op = static::operation($d);
        $op?->update(['qty_good' => $op->qty_good + $value]);
    }

    /** Satu peringatan terbuka per ukuran, supaya alat yang terus melapor tidak membanjiri pemberitahuan. */
    protected static function watch(IotDevice $d, string $metric, float $value): int
    {
        foreach ($d->limits ?? [] as $l) {
            if (Str::snake((string) $l['ukuran']) !== $metric) {
                continue;
            }
            $low = is_numeric($l['min'] ?? null) && $value < $l['min'];
            $high = is_numeric($l['maks'] ?? null) && $value > $l['maks'];
            if ((! $low && ! $high) || IotAlert::where('iot_device_id', $d->id)->where('metric', $metric)->where('status', 'baru')->exists()) {
                continue;
            }
            $text = $d->name.': '.$metric.' '.Rp::n($value, 2).($high ? ' di atas batas '.Rp::n($l['maks'], 2) : ' di bawah batas '.Rp::n($l['min'], 2));
            $fix = null;
            if (($l['tindakan'] ?? '') === 'perawatan' && $d->machine_id) {
                $fix = MaintenanceOrder::where('machine_id', $d->machine_id)->where('kind', 'perbaikan')->whereIn('status', ['dijadwalkan', 'dikerjakan'])->first()
                    ?? MaintenanceOrder::create(['machine_id' => $d->machine_id, 'kind' => 'perbaikan', 'date' => now(), 'description' => $text]);
            }
            IotAlert::create(['iot_device_id' => $d->id, 'metric' => $metric, 'value' => $value, 'message' => $text, 'maintenance_order_id' => $fix?->id]);
            $roles = Role::all()->filter(fn ($r) => array_intersect($r->permissions ?? [], ['*', 'manufaktur.*', 'manufaktur.proses']))->pluck('id');
            Notification::make()->title('Peringatan alat')->body($text.'.')->danger()->sendToDatabase(Tenant::require()->users()->wherePivotIn('role_id', $roles)->get());

            return 1;
        }

        return 0;
    }

    /** Deret terakhir untuk grafik kecil. */
    public static function series(int $deviceId, string $metric, int $n = 40): array
    {
        return IotReading::where('iot_device_id', $deviceId)->where('metric', $metric)->latest('id')->limit($n)->pluck('value')->map(fn ($v) => (float) $v)->reverse()->values()->all();
    }

    public static function prune(): int
    {
        return IotReading::where('at', '<', now()->subDays(90))->delete();
    }
}
