<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\IotDevice;
use App\Models\Weighing;
use App\Support\Once;

/** Penimbangan sekali (barang) atau dua kali (kendaraan: bruto lalu tara). */
class WeighService
{
    /** Berat terakhir dari timbangan yang tersambung. */
    public static function live(IotDevice $d): ?array
    {
        $s = $d->state ?? [];
        if (! isset($s['berat']) || ! $d->last_seen_at || $d->last_seen_at < now()->subSeconds(30)) {
            return null;
        }

        return ['berat' => (float) $s['berat'], 'satuan' => $s['satuan'] ?? 'kg', 'stabil' => $s['stabil'] ?? true];
    }

    protected static function assertWeight(float $w): void
    {
        if ($w <= 0 || $w > 1e7) {
            throw new BizException('Beratnya belum terbaca. Pastikan angka di timbangan sudah stabil.');
        }
    }

    /** Barang ditimbang sekali; taranya diketahui, misalnya berat keranjang. */
    public static function once(array $attrs, float $gross, float $tare = 0): Weighing
    {
        static::assertWeight($gross);
        if ($tare < 0 || $tare >= $gross) {
            throw new BizException('Tara harus lebih kecil dari bruto.');
        }

        return Weighing::create($attrs + ['date' => now(), 'gross' => $gross, 'tare' => $tare, 'net' => round($gross - $tare, 4), 'gross_at' => now(), 'tare_at' => now(), 'status' => 'selesai', 'user_id' => auth()->id()]);
    }

    /** Timbang pertama kendaraan, isi atau kosong. */
    public static function first(array $attrs, float $weight): Weighing
    {
        static::assertWeight($weight);
        $plate = strtoupper(trim((string) ($attrs['vehicle_plate'] ?? '')));
        if ($plate === '') {
            throw new BizException('Isi nomor polisi kendaraan.');
        }
        if (Weighing::where('vehicle_plate', $plate)->where('status', 'menunggu')->exists()) {
            throw new BizException("$plate masih menunggu timbang kedua.");
        }

        return Weighing::create(['vehicle_plate' => $plate] + $attrs + ['date' => now(), 'gross' => $weight, 'gross_at' => now(), 'status' => 'menunggu', 'user_id' => auth()->id()]);
    }

    /** Timbang kedua. Yang lebih berat menjadi bruto, jadi berlaku untuk muat maupun bongkar. */
    public static function second(Weighing $w, float $weight): Weighing
    {
        return Once::run($w, function () use ($w, $weight) {
            if ($w->status !== 'menunggu') {
                throw new BizException('Penimbangan ini sudah selesai.');
            }
            static::assertWeight($weight);
            if (abs($weight - $w->gross) < 0.0001) {
                throw new BizException('Berat kedua sama dengan yang pertama.');
            }
            [$gross, $tare] = [max($weight, $w->gross), min($weight, $w->gross)];
            $w->update(['gross' => $gross, 'tare' => $tare, 'net' => round($gross - $tare, 4), 'tare_at' => now(), 'status' => 'selesai']);

            return $w;
        });
    }
}
