<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Employee;
use App\Models\SalesTarget;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Pencapaian dan komisi sales per bulan. */
class CommissionService
{
    /** Penjualan bersih (sebelum pajak, dikurangi retur) milik satu sales. */
    public static function achieved(int $employeeId, string $period): float
    {
        $start = Carbon::parse($period.'-01');
        $sum = fn (string $type) => (float) Document::where('type', $type)->where('is_dp', false)->whereIn('status', ['terbuka', 'selesai'])
            ->where('salesperson_id', $employeeId)->whereBetween('date', [$start->format('Y-m-d'), $start->copy()->endOfMonth()->format('Y-m-d')])
            // Bila komisi dihitung dari yang sudah dibayar, hanya faktur lunas yang masuk.
            ->when($type === 'faktur_jual' && Tenant::setting('sales.commission_basis') === 'lunas', fn ($q) => $q->where('status', 'selesai'))
            ->sum(DB::raw('(total - tax_total - shipping + dp_applied) * rate'));

        return round($sum('faktur_jual') - $sum('retur_jual'), 2);
    }

    public static function amount(Employee $e, string $period): float
    {
        return static::row($e->id, $period)['komisi'];
    }

    public static function row(int $employeeId, string $period): array
    {
        $target = SalesTarget::where('employee_id', $employeeId)->where('period', $period)->first();
        $achieved = static::achieved($employeeId, $period);
        $goal = (float) ($target->target ?? 0);

        return [
            'target' => $goal,
            'capaian' => $achieved,
            'persen' => $goal > 0 ? round($achieved / $goal * 100, 1) : null,
            'komisi' => round(max(0, $achieved) * ($target->commission_pct ?? 0) / 100 + ($goal > 0 && $achieved >= $goal ? $target->bonus : 0)),
        ];
    }
}
