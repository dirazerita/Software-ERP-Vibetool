<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\IncidentAction;
use App\Models\Role;
use App\Models\WasteRecord;
use App\Models\WorkPermit;
use App\Support\Once;
use App\Support\Tenant;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

/** Keselamatan dan kesehatan kerja: insiden, izin kerja, risiko, inspeksi, dan angka kekerapan kecelakaan. */
class SafetyService
{
    public const KINDS = ['fatal' => 'Meninggal', 'lti' => 'Cedera, tidak masuk kerja', 'rwdc' => 'Cedera, pindah tugas sementara', 'mtc' => 'Perlu perawatan medis', 'fac' => 'Cukup P3K', 'near_miss' => 'Nyaris celaka', 'properti' => 'Kerusakan barang'];

    public const PERMITS = ['panas' => 'Pekerjaan panas', 'tinggi' => 'Bekerja di ketinggian', 'ruang' => 'Ruang terbatas', 'listrik' => 'Pekerjaan listrik', 'gali' => 'Penggalian', 'angkat' => 'Pengangkatan', 'umum' => 'Pekerjaan umum'];

    public const LIKELY = [1 => '1 Sangat jarang', 2 => '2 Jarang', 3 => '3 Mungkin', 4 => '4 Sering', 5 => '5 Hampir pasti'];

    public const SEVERE = [1 => '1 Sangat ringan', 2 => '2 Ringan', 3 => '3 Sedang', 4 => '4 Berat', 5 => '5 Fatal'];

    protected const GUARDS = [
        'panas' => ['Alat pemadam api di tempat', 'Bahan mudah terbakar disingkirkan', 'Penjaga api ditunjuk', 'Kacamata dan sarung tangan las'],
        'tinggi' => ['Full body harness dan titik kait', 'Perancah sudah diperiksa', 'Area di bawah dibatasi'],
        'ruang' => ['Kadar oksigen dan gas sudah diukur', 'Ventilasi berjalan', 'Penjaga di pintu masuk', 'Alat penyelamat siap'],
        'listrik' => ['Sumber listrik diputus dan dikunci (LOTO)', 'Sudah diuji tidak bertegangan', 'Sarung tangan isolasi'],
        'gali' => ['Jalur pipa dan kabel sudah dicek', 'Dinding galian ditopang', 'Pagar pembatas terpasang'],
        'angkat' => ['Beban di bawah batas alat angkat', 'Sling sudah diperiksa', 'Juru ikat dan operator bersertifikat'],
        'umum' => ['Alat pelindung diri lengkap', 'Area kerja dibatasi'],
    ];

    public static function color(int $score): string
    {
        return $score >= 15 ? 'danger' : ($score >= 8 ? 'warning' : 'success');
    }

    public static function score(array $d): array
    {
        return ['score' => (int) $d['likelihood'] * (int) $d['severity'], 'score_after' => (int) $d['likelihood_after'] * (int) $d['severity_after']] + $d;
    }

    public static function checklist(): array
    {
        return array_map(fn ($n) => ['nama' => $n, 'hasil' => 'sesuai', 'ket' => null], ['Jalur evakuasi bebas hambatan', 'Alat pemadam api terisi dan mudah dijangkau', 'Kotak P3K lengkap', 'Karyawan memakai alat pelindung diri', 'Kabel dan panel listrik aman', 'Pelindung mesin terpasang', 'Bahan kimia berlabel dan tersimpan benar', 'Lantai bersih dan tidak licin']);
    }

    public static function inspect(array $d): array
    {
        $rows = collect($d['items'] ?? [])->where('hasil', '!=', 'na');

        return ['score' => $rows->isEmpty() ? 0 : round($rows->where('hasil', 'sesuai')->count() / $rows->count() * 100, 2)] + $d;
    }

    public static function permit(array $d): array
    {
        if (Carbon::parse($d['ends_at']) <= Carbon::parse($d['starts_at'])) {
            throw new BizException('Waktu berakhir harus setelah waktu mulai.');
        }
        if (empty($d['controls'])) {
            $d['controls'] = array_map(fn ($n) => ['nama' => $n, 'siap' => false], self::GUARDS[$d['kind']] ?? self::GUARDS['umum']);
        }

        return $d + ['user_id' => auth()->id()];
    }

    public static function approve(WorkPermit $p): void
    {
        Once::run($p, function () use ($p) {
            if ($p->status !== 'menunggu') {
                throw new BizException('Izin ini sudah diputuskan.');
            }
            if ($p->ends_at <= now()) {
                throw new BizException('Masa berlakunya sudah lewat. Ubah dulu waktunya.');
            }
            $wait = collect($p->controls ?? [])->reject(fn ($c) => $c['siap'] ?? false)->pluck('nama');
            if ($wait->isNotEmpty()) {
                throw new BizException('Belum siap: '.$wait->implode(', ').'.');
            }
            $p->update(['status' => 'disetujui', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        });
    }

    public static function close(Incident $i): void
    {
        if (! $i->root_cause) {
            throw new BizException('Isi akar masalahnya sebelum menutup insiden.');
        }
        if ($i->actions()->whereNull('done_at')->exists()) {
            throw new BizException('Masih ada tindakan perbaikan yang belum selesai.');
        }
        $i->update(['status' => 'selesai', 'closed_at' => now()]);
    }

    /** Jam kerja dari absensi; bila kosong diperkirakan dari jumlah karyawan. @return array{0: float, 1: bool} */
    public static function hours(string $from, string $to): array
    {
        $h = Attendance::whereBetween('date', [$from, $to])->sum('worked_minutes') / 60;
        if ($h > 0) {
            return [round($h, 1), false];
        }

        return [Employee::where('status', 'aktif')->count() * HrService::workingDays($from, $to) * 8.0, true];
    }

    public static function rates(string $from, string $to): array
    {
        [$hours, $guess] = static::hours($from, $to);
        $rows = Incident::whereBetween('occurred_at', [$from.' 00:00:00', $to.' 23:59:59'])->get();
        $count = array_map(fn ($k) => $rows->where('kind', $k)->count(), array_combine(array_keys(self::KINDS), array_keys(self::KINDS)));
        $lost = $count['fatal'] + $count['lti'];
        $all = $lost + $count['rwdc'] + $count['mtc'];
        $base = (float) Tenant::setting('safety.base', 1000000);
        $days = (int) $rows->sum('lost_days') + $count['fatal'] * 6000;
        $last = Incident::whereIn('kind', ['fatal', 'lti'])->max('occurred_at');
        $rate = fn (float $n, float $b) => $hours > 0 ? round($n * $b / $hours, 2) : 0.0;

        return ['jam' => $hours, 'perkiraan' => $guess, 'jumlah' => $count, 'hari_hilang' => $days, 'kekerapan' => $rate($lost, 1000000), 'keparahan' => $rate($days, 1000000), 'trir' => $rate($all, $base), 'dasar' => $base, 'aman_sejak' => $last ? (int) Carbon::parse($last)->startOfDay()->diffInDays(now()->startOfDay()) : null];
    }

    /** Kecelakaan kerja yang belum dicatat pelaporannya dalam 2 x 24 jam. */
    public static function unreported(): Collection
    {
        return Incident::with('employee')->whereIn('kind', ['fatal', 'lti', 'rwdc', 'mtc'])->whereNull('reported_at')->where('occurred_at', '>=', now()->subDays(60))->orderBy('occurred_at')->get();
    }

    /** Sisa limbah di tempat simpan, masuk pertama keluar pertama. */
    public static function waste(): array
    {
        $out = [];
        foreach (WasteRecord::orderBy('date')->orderBy('id')->get()->groupBy(fn ($r) => $r->name.'|'.$r->code.'|'.$r->unit) as $rows) {
            $gone = (float) $rows->where('direction', 'keluar')->sum('qty');
            $left = 0.0;
            $since = null;
            foreach ($rows->where('direction', 'masuk') as $r) {
                $use = min($gone, $r->qty);
                $gone -= $use;
                if ($r->qty - $use > 0.0001) {
                    $since ??= $r->date;
                    $left += $r->qty - $use;
                }
            }
            $f = $rows->first();
            if ($left > 0.0001) {
                $age = (int) $since->diffInDays(now());
                $limit = (int) Tenant::setting('safety.waste_days', 90);
                $out[] = ['nama' => $f->name, 'kode' => $f->code, 'sisa' => $left, 'satuan' => $f->unit, 'sejak' => $since, 'umur' => $age, 'batas' => $f->code ? $limit - $age : null];
            }
        }

        return $out;
    }

    /** Pengingat harian untuk penanggung jawab K3. */
    public static function remind(): int
    {
        $lines = array_filter([
            ($n = static::unreported()->count()) ? "$n kecelakaan kerja belum dicatat pelaporannya ke Disnaker" : null,
            ($n = WorkPermit::where('status', 'disetujui')->where('ends_at', '<', now())->count()) ? "$n izin kerja sudah lewat waktu tetapi belum ditutup" : null,
            ($n = count(array_filter(static::waste(), fn ($w) => $w['batas'] !== null && $w['batas'] <= 14))) ? "$n limbah B3 mendekati batas simpan" : null,
            ($n = IncidentAction::whereNull('done_at')->where('due_date', '<', now()->format('Y-m-d'))->whereHas('incident')->count()) ? "$n tindakan perbaikan lewat tenggat" : null,
        ]);
        if (! $lines) {
            return 0;
        }
        $roles = Role::all()->filter(fn ($r) => array_intersect($r->permissions ?? [], ['*', 'lingkungan.*', 'lingkungan.proses']))->pluck('id');
        $users = Tenant::require()->users()->wherePivotIn('role_id', $roles)->get();
        Notification::make()->title('Pengingat K3')->body(implode('. ', $lines).'.')->warning()->sendToDatabase($users);

        return $users->count();
    }
}
