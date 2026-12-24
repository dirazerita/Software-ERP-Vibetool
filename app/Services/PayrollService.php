<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PaymentBatchItem;
use App\Models\PayrollComponent;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Support\Once;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Penggajian bulanan dan THR: BPJS, PPh 21, lembur, kasbon, dan jurnalnya. */
class PayrollService
{
    public static function rate(string $key): float
    {
        return (float) Tenant::setting("payroll.$key", config("erp.payroll.$key"));
    }

    /** Iuran BPJS dari upah tetap (gaji pokok + tunjangan tetap). */
    public static function bpjs(Employee $e, float $wage): array
    {
        $health = min($wage, static::rate('health_cap'));
        $pension = min($wage, static::rate('jp_cap'));
        $pct = fn (float $base, string $key) => round($base * static::rate($key) / 100);

        return [
            'jht_karyawan' => $e->bpjs_jht ? $pct($wage, 'jht_employee') : 0,
            'jp_karyawan' => $e->bpjs_jp ? $pct($pension, 'jp_employee') : 0,
            'kesehatan_karyawan' => $e->bpjs_health ? $pct($health, 'health_employee') : 0,
            'jht_perusahaan' => $e->bpjs_jht ? $pct($wage, 'jht_employer') : 0,
            'jp_perusahaan' => $e->bpjs_jp ? $pct($pension, 'jp_employer') : 0,
            'jkk_perusahaan' => $e->bpjs_jht ? $pct($wage, 'jkk_employer') : 0,
            'jkm_perusahaan' => $e->bpjs_jht ? $pct($wage, 'jkm_employer') : 0,
            'kesehatan_perusahaan' => $e->bpjs_health ? $pct($health, 'health_employer') : 0,
        ];
    }

    /** Hitung (ulang) semua slip dalam satu periode gaji yang masih draf. */
    public static function calculate(PayrollRun $run): PayrollRun
    {
        if ($run->status !== 'draft') {
            throw new BizException('Penggajian ini sudah diposting.');
        }

        return DB::transaction(function () use ($run) {
            $run->payslips()->delete();
            $start = Carbon::parse($run->period.'-01');
            $end = $start->copy()->endOfMonth();
            $employees = Employee::where('joined_at', '<=', $end->format('Y-m-d'))
                ->where(fn ($q) => $q->where('status', 'aktif')->orWhere('resigned_at', '>=', $start->format('Y-m-d')))->orderBy('code')->get();
            foreach ($employees as $e) {
                $data = $run->kind === 'thr' ? static::thr($e, $run) : static::monthly($e, $run, $start, $end);
                $data && Payslip::create($data + ['payroll_run_id' => $run->id, 'employee_id' => $e->id]);
            }
            $sum = $run->payslips()->selectRaw('COUNT(*) c, COALESCE(SUM(gross),0) g, COALESCE(SUM(deductions),0) d, COALESCE(SUM(bpjs_employer),0) b, COALESCE(SUM(net),0) n')->toBase()->first();
            $run->update(['employees_count' => $sum->c, 'gross' => $sum->g, 'deductions' => $sum->d, 'employer_cost' => $sum->b, 'net' => $sum->n]);

            return $run->refresh();
        });
    }

    protected static function monthly(Employee $e, PayrollRun $run, Carbon $start, Carbon $end): array
    {
        $from = $start->copy()->max($e->joined_at ?? $start);
        $to = $end->copy()->startOfDay()->min($e->resigned_at ?? $end);
        $workDays = max(1, static::rate('work_days'));
        $days = HrService::workingDays($start, $end) ?: $workDays;
        $portion = $from > $start || $to < $end->copy()->startOfDay() ? min(1, HrService::workingDays($from, $to) / $days) : 1;

        $base = round($e->base_salary * $portion);
        $allowance = round($e->allowance * $portion);
        $wage = $e->base_salary + $e->allowance;
        $present = Attendance::where('employee_id', $e->id)->whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])->whereIn('status', ['hadir', 'terlambat', 'dinas'])->count();
        $meal = round($e->meal_per_day * $present);
        $overtimeRows = OvertimeRequest::where('employee_id', $e->id)->where('status', 'disetujui')->whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])->get();
        $overtime = round($overtimeRows->sum('amount'));

        $earn = array_filter(['Gaji pokok' => $base, 'Tunjangan tetap' => $allowance, 'Uang makan' => $meal, 'Lembur' => $overtime]);
        $cut = [];
        $untaxed = 0;
        $own = $e->components()->get()->keyBy('payroll_component_id');
        foreach (PayrollComponent::where('is_active', true)->get() as $c) {
            if (! $c->for_all && ! $own->has($c->id)) {
                continue;
            }
            $amount = round(($own->get($c->id)?->amount ?: $c->amount) + $e->base_salary * $c->percent / 100);
            if (! $amount) {
                continue;
            }
            if ($c->kind === 'potongan') {
                $cut[$c->name] = $amount;
            } else {
                $earn[$c->name] = ($earn[$c->name] ?? 0) + $amount;
                $c->taxable || $untaxed += $amount;
            }
        }
        if (Tenant::setting('payroll.include_commission', false) && ($commission = CommissionService::amount($e, $run->period))) {
            $earn['Komisi penjualan'] = $commission;
        }

        // Potongan tidak masuk: cuti tanpa gaji dan, bila diaktifkan, alpa.
        $unpaid = static::unpaidDays($e, $start, $end);
        if (Tenant::setting('payroll.deduct_absence', false)) {
            $unpaid += Attendance::where('employee_id', $e->id)->whereBetween('date', [$start->format('Y-m-d'), $end->format('Y-m-d')])->where('status', 'alpa')->count();
        }
        $absence = round(min($base + $allowance, $unpaid * $wage / $workDays));

        $bpjs = static::bpjs($e, $wage);
        $bpjsEmployee = $bpjs['jht_karyawan'] + $bpjs['jp_karyawan'] + $bpjs['kesehatan_karyawan'];
        $bpjsEmployer = array_sum($bpjs) - $bpjsEmployee;
        $gross = array_sum($earn) - $absence;
        // Premi JKK, JKM, dan kesehatan yang dibayar perusahaan termasuk penghasilan bruto pajak.
        $taxable = $gross - $untaxed + $bpjs['jkk_perusahaan'] + $bpjs['jkm_perusahaan'] + $bpjs['kesehatan_perusahaan'];
        $tax = static::tax($e, $run, $taxable, $bpjs['jht_karyawan'] + $bpjs['jp_karyawan']);

        $loan = 0;
        foreach (EmployeeLoan::where('employee_id', $e->id)->where('status', 'berjalan')->get() as $row) {
            $loan += min($row->installment, $row->amount - $row->paid);
        }
        $loan = min($loan, max(0, $gross - $bpjsEmployee - $tax['tax'] - array_sum($cut)));
        $deductions = $bpjsEmployee + $tax['tax'] + $loan + array_sum($cut);

        return [
            'gross' => $gross, 'taxable' => $taxable, 'pph21' => $tax['tax'], 'ter_category' => $tax['category'], 'ter_rate' => $tax['rate'],
            'bpjs_employee' => $bpjsEmployee, 'bpjs_employer' => $bpjsEmployer, 'loan_deduction' => $loan, 'absence_deduction' => $absence,
            'overtime' => $overtime, 'deductions' => $deductions, 'net' => $gross - $deductions, 'days_worked' => $present,
            'details' => ['pendapatan' => $earn, 'potongan' => $cut, 'bpjs' => $bpjs, 'hari_potong' => $unpaid, 'metode_pajak' => $tax['method']],
        ];
    }

    /** THR: satu bulan upah, atau sebanding masa kerja bila di bawah 12 bulan. */
    protected static function thr(Employee $e, PayrollRun $run): ?array
    {
        $months = (int) floor($e->joined_at->diffInMonths($run->date));
        if ($months < 1 || $e->status !== 'aktif') {
            return null;
        }
        $wage = $e->base_salary + $e->allowance;
        $gross = round($wage * min(12, $months) / 12);
        $tax = static::tax($e, $run, $gross, 0);

        return [
            'gross' => $gross, 'taxable' => $gross, 'pph21' => $tax['tax'], 'ter_category' => $tax['category'], 'ter_rate' => $tax['rate'],
            'deductions' => $tax['tax'], 'net' => $gross - $tax['tax'],
            'details' => ['pendapatan' => ['THR keagamaan' => $gross], 'potongan' => [], 'bpjs' => [], 'masa_kerja_bulan' => $months, 'metode_pajak' => $tax['method']],
        ];
    }

    /**
     * TER atas seluruh penghasilan bulan itu, dikurangi pajak dari slip lain di bulan yang sama.
     * Desember atau bulan keluar: hitung setahun dengan Pasal 17 dikurangi yang sudah dipotong.
     */
    protected static function tax(Employee $e, PayrollRun $run, float $taxable, float $deductible): array
    {
        $year = substr($run->period, 0, 4);
        $others = Payslip::where('employee_id', $e->id)->where('payroll_run_id', '!=', $run->id)
            ->whereHas('payrollRun', fn ($q) => $q->where('period', 'like', $year.'-%')->where('period', '<=', $run->period)->where('status', '!=', 'draft'))->with('payrollRun')->get();
        $same = $others->filter(fn ($s) => $s->payrollRun->period === $run->period);
        $last = $run->kind === 'bulanan' && (str_ends_with($run->period, '-12') || ($e->resigned_at && $e->resigned_at->format('Y-m') === $run->period));
        if ($last) {
            $gross = $others->sum('taxable') + $taxable;
            $dues = $deductible + $others->sum(fn ($s) => ($s->details['bpjs']['jht_karyawan'] ?? 0) + ($s->details['bpjs']['jp_karyawan'] ?? 0));
            $months = $others->map(fn ($s) => $s->payrollRun->period)->push($run->period)->unique()->count();
            $tax = Pph21::annual($e->ptkp, $gross, $dues, $months) - $others->sum('pph21');

            return ['tax' => $tax, 'category' => Pph21::category($e->ptkp), 'rate' => 0, 'method' => 'Pasal 17 setahun ('.$months.' bulan)'];
        }
        $month = Pph21::monthly($e->ptkp, $taxable + $same->sum('taxable'));

        return ['tax' => max(0, $month['tax'] - $same->sum('pph21')), 'category' => $month['category'], 'rate' => $month['rate'], 'method' => 'TER'];
    }

    protected static function unpaidDays(Employee $e, Carbon $start, Carbon $end): int
    {
        return (int) LeaveRequest::where('employee_id', $e->id)->where('status', 'disetujui')->whereHas('leaveType', fn ($q) => $q->where('is_paid', false))
            ->where('starts_at', '<=', $end->format('Y-m-d'))->where('ends_at', '>=', $start->format('Y-m-d'))->get()
            ->sum(fn ($l) => HrService::workingDays($l->starts_at->max($start), $l->ends_at->min($end)));
    }

    /** Posting: jurnal gaji, angsuran kasbon, dan kunci lembur. */
    public static function post(PayrollRun $run): void
    {
        Once::run($run, function () use ($run) {
            if ($run->status !== 'draft' || ! $run->payslips()->exists()) {
                throw new BizException('Hitung dulu gajinya, atau penggajian ini sudah diposting.');
            }
            DB::transaction(function () use ($run) {
                $slips = $run->payslips()->with('employee.department')->get();
                if ($slips->contains(fn ($s) => $s->net < 0)) {
                    throw new BizException('Ada karyawan dengan gaji bersih minus. Periksa potongannya dulu.');
                }
                $lines = [];
                foreach ($slips->groupBy(fn ($s) => $s->employee->department?->cost_center_id) as $center => $group) {
                    $dims = ['cost_center_id' => $center ?: null];
                    $lines[] = ['beban_gaji', $group->sum('gross') - $group->sum(fn ($s) => array_sum($s->details['potongan'] ?? [])), 0, $dims];
                    $lines[] = ['beban_bpjs', $group->sum('bpjs_employer'), 0, $dims];
                }
                $lines[] = ['hutang_gaji', 0, $slips->sum('net')];
                $lines[] = ['hutang_pph', 0, $slips->sum('pph21')];
                $lines[] = ['hutang_bpjs', 0, $slips->sum('bpjs_employee') + $slips->sum('bpjs_employer')];
                $lines[] = ['piutang_karyawan', 0, $slips->sum('loan_deduction')];
                $journal = Ledger::post(['date' => $run->date, 'type' => 'gaji', 'description' => $run->name], $lines, $run);
                foreach ($slips->where('loan_deduction', '>', 0) as $slip) {
                    $left = $slip->loan_deduction;
                    foreach (EmployeeLoan::where('employee_id', $slip->employee_id)->where('status', 'berjalan')->orderBy('date')->get() as $loan) {
                        $pay = min($left, $loan->installment, $loan->amount - $loan->paid);
                        $loan->update(['paid' => $loan->paid + $pay, 'status' => $loan->paid + $pay >= $loan->amount ? 'lunas' : 'berjalan']);
                        $left -= $pay;
                    }
                }
                $run->update(['status' => 'posted', 'journal_id' => $journal?->id]);
            });
        });
    }

    public static function pay(PayrollRun $run, int $accountId, mixed $date): void
    {
        Once::run($run, function () use ($run, $accountId, $date) {
            if ($run->status !== 'posted') {
                throw new BizException('Posting dulu penggajian ini.');
            }
            if (PaymentBatchItem::whereIn('payslip_id', $run->payslips()->pluck('id'))->where('status', '!=', 'gagal')->whereHas('paymentBatch', fn ($q) => $q->where('status', '!=', 'batal'))->exists()) {
                throw new BizException('Gaji ini sudah masuk daftar pembayaran massal. Selesaikan atau batalkan daftarnya dulu.');
            }
            DB::transaction(function () use ($run, $accountId, $date) {
                $journal = Ledger::post(['date' => $date, 'type' => 'gaji', 'description' => 'Pembayaran '.$run->name], [['hutang_gaji', $run->net, 0], [$accountId, 0, $run->net]], $run);
                $run->update(['status' => 'dibayar', 'payment_journal_id' => $journal?->id]);
            });
        });
    }

    /** Berkas transfer massal: bank, nomor rekening, nama, jumlah. */
    public static function transferRows(PayrollRun $run): array
    {
        return $run->payslips()->with('employee')->get()->map(fn ($s) => [
            $s->employee->code, $s->employee->name, $s->employee->bank_name, $s->employee->bank_number, $s->employee->bank_holder ?: $s->employee->name, $s->net,
        ])->all();
    }
}
