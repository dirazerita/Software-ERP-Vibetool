<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\ExpenseClaim;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Support\Once;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class HrService
{
    /** Hari kerja di antara dua tanggal (Senin-Jumat atau Senin-Sabtu, di luar hari libur). */
    public static function workingDays(mixed $from, mixed $to): int
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        if ($to < $from) {
            return 0;
        }
        $six = (int) Tenant::setting('hr.week_days', 5) === 6;
        $holidays = Holiday::whereBetween('date', [$from->format('Y-m-d'), $to->format('Y-m-d')])->pluck('date')->map(fn ($d) => $d->format('Y-m-d'))->flip();
        $days = 0;
        for ($d = $from->copy(); $d <= $to; $d->addDay()) {
            $off = $d->isSunday() || (! $six && $d->isSaturday()) || $holidays->has($d->format('Y-m-d'));
            $off || $days++;
        }

        return $days;
    }

    /** Absen masuk atau pulang. Lokasi dicek bila radius kantor diatur. */
    public static function clock(Employee $e, ?float $lat = null, ?float $lng = null, string $source = 'web', ?Carbon $at = null, ?string $photo = null, ?float $accuracy = null, bool $mocked = false): Attendance
    {
        $at ??= now();
        $distance = null;
        if ($mocked) {
            throw new BizException('Ponsel Anda memakai lokasi palsu. Matikan aplikasi lokasi tiruan lalu coba lagi.');
        }
        if (! $photo && Tenant::setting('hr.selfie', false)) {
            throw new BizException('Absen memerlukan foto wajah. Izinkan kamera lalu coba lagi.');
        }
        $flags = static::suspicious($e, $lat, $lng, $accuracy);
        $office = Tenant::setting('hr.office');
        if (! empty($office['lat']) && ! empty($office['radius'])) {
            if ($lat === null || $lng === null) {
                throw new BizException('Lokasi tidak terbaca. Izinkan akses lokasi lalu coba lagi.');
            }
            $distance = (int) round(static::distance($lat, $lng, (float) $office['lat'], (float) $office['lng']));
            if ($distance > (int) $office['radius'] && ! Tenant::setting('hr.allow_outside', false)) {
                throw new BizException("Anda berada $distance m dari kantor, di luar radius {$office['radius']} m.");
            }
        }
        $row = Attendance::where('employee_id', $e->id)->where('date', $at->format('Y-m-d'))->first();
        // Shift malam: pulang esok hari menutup absen kemarin.
        if (! $row && $e->shift?->is_night && $at->hour < 12) {
            $row = Attendance::where('employee_id', $e->id)->where('date', $at->copy()->subDay()->format('Y-m-d'))->whereNull('check_out')->first();
        }
        if (! $row || ! $row->check_in) {
            $late = static::lateMinutes($e, $at);

            return Attendance::updateOrCreate(['employee_id' => $e->id, 'date' => $at->format('Y-m-d')], [
                'check_in' => $at, 'lat_in' => $lat, 'lng_in' => $lng, 'distance_in' => $distance, 'late_minutes' => $late,
                'status' => $late ? 'terlambat' : 'hadir', 'source' => $source, 'photo_in' => $photo, 'flags' => $flags,
            ]);
        }
        if ($row->check_out) {
            throw new BizException('Anda sudah absen masuk dan pulang hari ini.');
        }
        $minutes = (int) $row->check_in->diffInMinutes($at);
        if ($minutes < 1) {
            throw new BizException('Absen masuk baru saja tercatat.');
        }
        $row->update(['check_out' => $at, 'lat_out' => $lat, 'lng_out' => $lng, 'photo_out' => $photo, 'flags' => $flags ?: $row->flags, 'worked_minutes' => static::worked($e, $minutes)]);

        return $row;
    }

    protected static function lateMinutes(Employee $e, Carbon $at): int
    {
        if (! $e->shift) {
            return 0;
        }
        $minutes = (int) Carbon::parse($at->format('Y-m-d').' '.$e->shift->starts)->diffInMinutes($at, false);

        return $minutes > $e->shift->tolerance_minutes ? $minutes : 0;
    }

    protected static function worked(Employee $e, int $minutes): int
    {
        return max(0, $minutes - ($minutes > 300 ? ($e->shift->break_minutes ?? 60) : 0));
    }

    /** Tanda untuk diperiksa SDM, bukan penolakan: titik GPS sungguhan selalu sedikit bergeser tiap hari. */
    protected static function suspicious(Employee $e, ?float $lat, ?float $lng, ?float $accuracy): ?string
    {
        if ($lat === null || $lng === null) {
            return null;
        }
        $same = Attendance::where('employee_id', $e->id)->whereNotNull('lat_in')->latest('date')->limit(3)->get()->filter(fn ($a) => abs($a->lat_in - $lat) < 0.0000001 && abs($a->lng_in - $lng) < 0.0000001)->count();

        return match (true) {
            $same >= 3 => 'Titik lokasi sama persis berhari-hari',
            $accuracy !== null && $accuracy > 500 => 'Lokasi kurang akurat ('.round($accuracy).' m)',
            default => null,
        };
    }

    /** Catatan mesin absensi: yang paling awal menjadi jam masuk, yang paling akhir menjadi jam pulang. */
    public static function punch(Employee $e, Carbon $at, string $source = 'mesin'): Attendance
    {
        return DB::transaction(function () use ($e, $at, $source) {
            $row = Attendance::where('employee_id', $e->id)->where('date', $at->format('Y-m-d'))->lockForUpdate()->first();
            if (! $row?->check_in && $e->shift?->is_night && $at->hour < 12) {
                $night = Attendance::where('employee_id', $e->id)->where('date', $at->copy()->subDay()->format('Y-m-d'))->whereNotNull('check_in')->lockForUpdate()->first();
                $row = $night ?: $row;
            }
            $in = $row?->check_in;
            $out = $row?->check_out;
            if (! $in) {
                $in = $at;
            } elseif ($at < $in) {
                $out ??= $in->diffInMinutes($at, true) >= 1 ? $in : null;
                $in = $at;
            } elseif ($in->diffInMinutes($at, true) >= 1 && (! $out || $at > $out)) {
                $out = $at;
            }
            $late = static::lateMinutes($e, $in);
            $data = ['check_in' => $in, 'check_out' => $out, 'late_minutes' => $late, 'status' => $late ? 'terlambat' : 'hadir', 'worked_minutes' => $out ? static::worked($e, (int) $in->diffInMinutes($out, true)) : 0, 'source' => $row?->check_in ? $row->source : $source];
            if ($row) {
                $row->update($data);

                return $row;
            }

            return Attendance::create(['employee_id' => $e->id, 'date' => $at->format('Y-m-d')] + $data);
        });
    }

    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function leaveBalance(Employee $e, ?int $year = null): int
    {
        $year ??= (int) now()->format('Y');

        return (int) $e->leave_quota - (int) LeaveRequest::where('employee_id', $e->id)->whereIn('status', ['disetujui'])
            ->whereHas('leaveType', fn ($q) => $q->where('deduct_quota', true))->whereBetween('starts_at', ["$year-01-01", "$year-12-31"])->sum('days');
    }

    public static function requestLeave(array $data): LeaveRequest
    {
        $days = static::workingDays($data['starts_at'], $data['ends_at']);
        if ($days < 1) {
            throw new BizException('Tanggal cuti tidak berisi hari kerja.');
        }
        $overlap = LeaveRequest::where('employee_id', $data['employee_id'])->whereIn('status', ['menunggu', 'disetujui'])
            ->where('starts_at', '<=', Carbon::parse($data['ends_at'])->format('Y-m-d'))->where('ends_at', '>=', Carbon::parse($data['starts_at'])->format('Y-m-d'))->exists();
        if ($overlap) {
            throw new BizException('Sudah ada pengajuan cuti di tanggal itu.');
        }
        $leave = new LeaveRequest($data + ['days' => $days]);
        $type = $leave->leaveType;
        if ($type?->max_days && $days > $type->max_days) {
            throw new BizException("{$type->name} paling lama {$type->max_days} hari.");
        }
        if ($type?->deduct_quota && $days > static::leaveBalance($leave->employee, $leave->starts_at->year)) {
            throw new BizException('Sisa cuti tidak cukup.');
        }
        $leave->save();
        ApprovalService::request($leave, 'cuti', $days);

        return $leave;
    }

    public static function approveLeave(LeaveRequest $leave): void
    {
        Once::run($leave, function () use ($leave) {
            DB::transaction(function () use ($leave) {
                if ($leave->status !== 'menunggu') {
                    throw new BizException('Pengajuan cuti ini sudah diproses.');
                }
                $leave->update(['status' => 'disetujui', 'approved_by' => auth()->id(), 'approved_at' => now()]);
                for ($d = $leave->starts_at->copy(); $d <= $leave->ends_at; $d->addDay()) {
                    if (static::workingDays($d, $d)) {
                        Attendance::firstOrCreate(['employee_id' => $leave->employee_id, 'date' => $d->format('Y-m-d')], ['status' => 'cuti', 'source' => 'cuti', 'notes' => $leave->leaveType?->name]);
                    }
                }
            });
        });
    }

    /** Upah lembur PP 35/2021: per jam 1/173 upah sebulan. */
    public static function overtimePay(Employee $e, float $hours, bool $holiday): float
    {
        $hourly = ($e->base_salary + $e->allowance) / 173;
        if (! $holiday) {
            $units = min($hours, 1) * 1.5 + max(0, $hours - 1) * 2;
        } else {
            $normal = (int) Tenant::setting('hr.week_days', 5) === 6 ? 7 : 8;
            $units = min($hours, $normal) * 2 + min(1, max(0, $hours - $normal)) * 3 + max(0, $hours - $normal - 1) * 4;
        }

        return round($hourly * $units);
    }

    public static function approveOvertime(OvertimeRequest $o): void
    {
        $o->update(['status' => 'disetujui', 'approved_by' => auth()->id(), 'approved_at' => now(), 'amount' => static::overtimePay($o->employee, $o->hours, $o->is_holiday)]);
    }

    /** Klaim disetujui: beban diakui, perusahaan berhutang ke karyawan. */
    public static function approveClaim(ExpenseClaim $claim): void
    {
        Once::run($claim, function () use ($claim) {
            DB::transaction(function () use ($claim) {
                if ($claim->status !== 'menunggu') {
                    throw new BizException('Klaim ini sudah diproses.');
                }
                $rows = $claim->lines()->get();
                if ($rows->isEmpty()) {
                    throw new BizException('Klaim belum punya rincian.');
                }
                $lines = $rows->map(fn ($l) => [$l->account_id ?: 'beban_umum', $l->amount, 0, ['description' => $l->description, 'project_id' => $claim->project_id]])->all();
                $lines[] = ['hutang_reimburse', 0, $rows->sum('amount')];
                $journal = Ledger::post(['date' => $claim->date, 'type' => 'klaim', 'description' => 'Klaim '.$claim->number.' - '.$claim->employee?->name], $lines, $claim);
                $claim->update(['status' => 'disetujui', 'total' => $rows->sum('amount'), 'approved_by' => auth()->id(), 'journal_id' => $journal?->id]);
            });
        });
    }

    public static function payClaim(ExpenseClaim $claim, int $accountId, mixed $date): void
    {
        Once::run($claim, function () use ($claim, $accountId, $date) {
            if ($claim->status !== 'disetujui') {
                throw new BizException('Klaim ini belum disetujui atau sudah dibayar.');
            }
            DB::transaction(function () use ($claim, $accountId, $date) {
                Ledger::post(['date' => $date, 'type' => 'klaim', 'description' => 'Bayar klaim '.$claim->number], [['hutang_reimburse', $claim->total, 0], [$accountId, 0, $claim->total]], $claim);
                $claim->update(['status' => 'dibayar', 'account_id' => $accountId]);
            });
        });
    }

    public static function disburseLoan(EmployeeLoan $loan, int $accountId): void
    {
        Once::run($loan, function () use ($loan, $accountId) {
            if ($loan->status !== 'draft') {
                throw new BizException('Kasbon ini sudah dicairkan.');
            }
            DB::transaction(function () use ($loan, $accountId) {
                $journal = Ledger::post(['date' => $loan->date, 'type' => 'kasbon', 'description' => 'Kasbon '.$loan->number.' - '.$loan->employee?->name], [['piutang_karyawan', $loan->amount, 0], [$accountId, 0, $loan->amount]], $loan);
                $loan->update(['status' => 'berjalan', 'account_id' => $accountId, 'journal_id' => $journal?->id]);
            });
        });
    }
}
