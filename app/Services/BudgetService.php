<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Budget;
use App\Models\Document;
use App\Models\JournalLine;
use App\Support\Rp;

class BudgetService
{
    /** Realisasi satu anggaran dalam setahun atau sampai bulan tertentu. */
    public static function actual(Budget $budget, ?int $month = null, bool $onlyMonth = false): float
    {
        $from = sprintf('%d-%02d-01', $budget->year, $onlyMonth && $month ? $month : 1);
        $to = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $budget->year, $month ?? 12)));
        $sign = $budget->account?->type === 'pendapatan' ? -1 : 1;

        return $sign * round((float) JournalLine::whereBetween('date', [$from, $to])
            ->where('account_id', $budget->account_id)
            ->when($budget->cost_center_id, fn ($q) => $q->where('cost_center_id', $budget->cost_center_id))
            ->when($budget->project_id, fn ($q) => $q->where('project_id', $budget->project_id))
            ->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) AS v')->value('v'), 2);
    }

    /** Tahan permintaan atau pesanan beli yang melampaui anggaran bila anggarannya ditandai "blokir". */
    public static function check(Document $doc): void
    {
        $need = [];
        foreach ($doc->lines as $line) {
            if ($line->product?->type === 'stok') {
                continue;
            }
            $account = $line->account_id ?: ($line->product?->category?->cogs_account_id ?: Ledger::account('beban_umum')->id);
            $key = $account.'|'.($line->cost_center_id ?: $doc->cost_center_id).'|'.($line->project_id ?: $doc->project_id);
            $need[$key] = ($need[$key] ?? 0) + $line->total * $doc->rate;
        }
        foreach ($need as $key => $amount) {
            [$account, $center, $project] = explode('|', $key);
            $budgets = Budget::where('year', $doc->date->year)->where('block_over', true)->where('account_id', $account)
                ->where(fn ($q) => $q->whereNull('cost_center_id')->when($center, fn ($q) => $q->orWhere('cost_center_id', $center)))
                ->where(fn ($q) => $q->whereNull('project_id')->when($project, fn ($q) => $q->orWhere('project_id', $project)))->get();
            foreach ($budgets as $budget) {
                $left = $budget->total - static::actual($budget);
                if ($amount > $left + 0.01) {
                    throw new BizException("Melebihi anggaran \"{$budget->name}\": sisa ".Rp::f($left).', diminta '.Rp::f($amount).'.');
                }
            }
        }
    }
}
