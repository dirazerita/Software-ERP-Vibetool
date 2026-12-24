<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\Document;
use App\Models\Employee;
use App\Models\JournalLine;
use App\Models\Subscription;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Laporan keuangan langsung dari buku besar. */
class FinancialReports
{
    /** Mutasi (debit - kredit) per akun. $filters: branch_id, cost_center_id, project_id, book_id (standar akuntansi lain). */
    public static function movements(?string $from, string $to, array $filters = [], bool $skipClosing = false): Collection
    {
        $book = (int) ($filters['book_id'] ?? 0);
        unset($filters['book_id']);
        $rows = DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')
            ->where('l.company_id', Tenant::id())->where('l.date', '<=', $to)
            ->when($from, fn ($q) => $q->where('l.date', '>=', $from))
            ->when($skipClosing, fn ($q) => $q->where('j.type', '!=', 'tutup')->where(fn ($q) => $q->whereNull('j.reversal_of')
                ->orWhereNotIn('j.reversal_of', DB::table('journals')->where('company_id', Tenant::id())->where('type', 'tutup')->select('id'))))
            ->when(array_filter($filters), function ($q, $f) {
                foreach ($f as $key => $value) {
                    $q->where('l.'.$key, $value);
                }
            })
            ->groupBy('l.account_id')->selectRaw('l.account_id, COALESCE(SUM(l.debit),0) debit, COALESCE(SUM(l.credit),0) credit')->get()->keyBy('account_id');
        // Penyesuaian standar lain tidak dipecah per cabang, pusat biaya, atau proyek.
        if ($book && ! array_filter($filters)) {
            foreach (BookService::movements($book, $from, $to) as $id => $m) {
                $rows[$id] = (object) ['account_id' => $id, 'debit' => ($rows[$id]->debit ?? 0) + $m->debit, 'credit' => ($rows[$id]->credit ?? 0) + $m->credit];
            }
        }

        return $rows;
    }

    public static function trialBalance(string $from, string $to, array $filters = []): array
    {
        $before = static::movements(null, Carbon::parse($from)->subDay()->format('Y-m-d'), $filters);
        $during = static::movements($from, $to, $filters);
        $rows = [];
        foreach (Account::where('is_group', false)->orderBy('code')->get() as $a) {
            $open = ($before[$a->id]->debit ?? 0) - ($before[$a->id]->credit ?? 0);
            $d = (float) ($during[$a->id]->debit ?? 0);
            $c = (float) ($during[$a->id]->credit ?? 0);
            if (abs($open) < 0.005 && ! $d && ! $c) {
                continue;
            }
            $rows[] = ['id' => $a->id, 'kode' => $a->code, 'nama' => $a->name, 'awal' => round($open, 2), 'debit' => $d, 'kredit' => $c, 'akhir' => round($open + $d - $c, 2)];
        }

        return $rows;
    }

    /** Laba rugi. Pendapatan positif, beban positif, laba = selisihnya. */
    public static function income(string $from, string $to, array $filters = []): array
    {
        $moves = static::movements($from, $to, $filters, true);
        $sections = ['pendapatan' => [], 'hpp' => [], 'beban' => [], 'pendapatan_lain' => [], 'beban_lain' => []];
        foreach (Account::whereIn('type', ['pendapatan', 'beban'])->where('is_group', false)->orderBy('code')->get() as $a) {
            $value = round(($moves[$a->id]->debit ?? 0) - ($moves[$a->id]->credit ?? 0), 2);
            if (abs($value) < 0.005) {
                continue;
            }
            $sections[$a->subtype][] = ['id' => $a->id, 'kode' => $a->code, 'nama' => $a->name, 'nilai' => $a->type === 'pendapatan' ? -$value : $value];
        }
        $sum = array_map(fn ($rows) => round(array_sum(array_column($rows, 'nilai')), 2), $sections);
        $gross = $sum['pendapatan'] - $sum['hpp'];
        $operating = $gross - $sum['beban'];

        return ['bagian' => $sections, 'jumlah' => $sum, 'laba_kotor' => round($gross, 2), 'laba_usaha' => round($operating, 2), 'laba_bersih' => round($operating + $sum['pendapatan_lain'] - $sum['beban_lain'], 2)];
    }

    public static function balanceSheet(string $asOf, array $filters = []): array
    {
        $moves = static::movements(null, $asOf, $filters);
        $sections = ['aset' => [], 'kewajiban' => [], 'ekuitas' => []];
        $profit = 0.0;
        foreach (Account::where('is_group', false)->orderBy('code')->get() as $a) {
            $value = round(($moves[$a->id]->debit ?? 0) - ($moves[$a->id]->credit ?? 0), 2);
            if (in_array($a->type, ['pendapatan', 'beban'], true)) {
                $profit -= $value;

                continue;
            }
            if (abs($value) < 0.005) {
                continue;
            }
            $sections[$a->type][] = ['id' => $a->id, 'kode' => $a->code, 'nama' => $a->name, 'sub' => $a->subtype, 'nilai' => $a->type === 'aset' ? $value : -$value];
        }
        if (abs($profit) >= 0.005) {
            $sections['ekuitas'][] = ['id' => null, 'kode' => '', 'nama' => 'Laba berjalan', 'sub' => 'ekuitas', 'nilai' => round($profit, 2)];
        }
        $sum = array_map(fn ($rows) => round(array_sum(array_column($rows, 'nilai')), 2), $sections);

        return ['bagian' => $sections, 'jumlah' => $sum, 'seimbang' => abs($sum['aset'] - $sum['kewajiban'] - $sum['ekuitas']) < 0.05];
    }

    /** Arus kas metode langsung: lawan akun dari setiap jurnal yang menyentuh kas/bank. */
    public static function cashFlow(string $from, string $to): array
    {
        $cash = Account::whereIn('subtype', ['kas', 'bank'])->pluck('id')->all();
        $company = Tenant::id();
        $rows = DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->where('l.company_id', $company)->whereBetween('l.date', [$from, $to])->whereNotIn('l.account_id', $cash)
            ->whereIn('l.journal_id', DB::table('journal_lines')->where('company_id', $company)->whereBetween('date', [$from, $to])->whereIn('account_id', $cash)->select('journal_id'))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.type', 'a.subtype')->selectRaw('a.id, a.code, a.name, a.type, a.subtype, SUM(l.credit - l.debit) nilai')->orderBy('a.code')->get();
        $sections = ['operasi' => [], 'investasi' => [], 'pendanaan' => []];
        foreach ($rows as $r) {
            if (abs($r->nilai) < 0.005) {
                continue;
            }
            $key = match (true) {
                in_array($r->subtype, ['aset_tetap', 'akum_susut'], true) => 'investasi',
                $r->type === 'ekuitas' || $r->subtype === 'kewajiban_panjang' => 'pendanaan',
                default => 'operasi',
            };
            $sections[$key][] = ['id' => $r->id, 'kode' => $r->code, 'nama' => $r->name, 'nilai' => round((float) $r->nilai, 2)];
        }
        $sum = array_map(fn ($x) => round(array_sum(array_column($x, 'nilai')), 2), $sections);
        $open = $cash ? Ledger::balance($cash, Carbon::parse($from)->subDay()->format('Y-m-d')) : 0;

        return ['bagian' => $sections, 'jumlah' => $sum, 'awal' => $open, 'bersih' => round(array_sum($sum), 2), 'akhir' => $cash ? Ledger::balance($cash, $to) : 0];
    }

    public static function ledger(int $accountId, string $from, string $to, array $filters = []): array
    {
        $open = Ledger::balance($accountId, Carbon::parse($from)->subDay()->format('Y-m-d'), null, array_filter($filters));
        $lines = JournalLine::with('journal', 'partner')->where('account_id', $accountId)->whereBetween('date', [$from, $to])
            ->when(array_filter($filters), fn ($q, $f) => $q->where($f))->orderBy('date')->orderBy('id')->limit(5000)->get();
        $balance = $open;
        $rows = $lines->map(function ($l) use (&$balance) {
            $balance = round($balance + $l->debit - $l->credit, 2);

            return ['tanggal' => $l->date->format('d/m/Y'), 'nomor' => $l->journal->number, 'jurnal' => $l->journal_id, 'keterangan' => $l->description ?: $l->journal->description, 'mitra' => $l->partner?->name, 'debit' => $l->debit, 'kredit' => $l->credit, 'saldo' => $balance];
        })->all();

        return ['awal' => $open, 'baris' => $rows, 'akhir' => $balance];
    }

    /** Umur piutang atau hutang per mitra. */
    public static function aging(string $type, ?string $asOf = null): array
    {
        $asOf = Carbon::parse($asOf ?? now())->startOfDay();
        $rows = [];
        $open = Document::with('partner')->where('type', $type)->where('status', 'terbuka')->where('date', '<=', $asOf->format('Y-m-d'))->get();
        foreach ($open as $d) {
            $left = round(($d->total - $d->paid) * $d->rate, 2);
            if ($left <= 0) {
                continue;
            }
            $late = (int) ($d->due_date ?? $d->date)->diffInDays($asOf, false);
            $bucket = match (true) {
                $late <= 0 => 'belum', $late <= 30 => 'h30', $late <= 60 => 'h60', $late <= 90 => 'h90', default => 'lebih',
            };
            $rows[$d->partner_id] ??= ['id' => $d->partner_id, 'nama' => $d->partner?->name, 'telepon' => $d->partner?->whatsapp ?: $d->partner?->phone, 'belum' => 0, 'h30' => 0, 'h60' => 0, 'h90' => 0, 'lebih' => 0, 'total' => 0];
            $rows[$d->partner_id][$bucket] += $left;
            $rows[$d->partner_id]['total'] += $left;
        }
        // Retur yang belum dipakai mengurangi saldo mitra.
        $credit = Document::where('type', $type === 'faktur_jual' ? 'retur_jual' : 'retur_beli')->where('status', 'selesai')->whereColumn('paid', '<', 'total')->with('partner')->get();
        foreach ($credit as $d) {
            $rows[$d->partner_id] ??= ['id' => $d->partner_id, 'nama' => $d->partner?->name, 'telepon' => null, 'belum' => 0, 'h30' => 0, 'h60' => 0, 'h90' => 0, 'lebih' => 0, 'total' => 0];
            $value = round(($d->total - $d->paid) * $d->rate, 2);
            $rows[$d->partner_id]['belum'] -= $value;
            $rows[$d->partner_id]['total'] -= $value;
        }
        usort($rows, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $rows;
    }

    /** Rekap PPN satu masa pajak. */
    public static function vat(string $period): array
    {
        $start = Carbon::parse($period.'-01');
        $range = [$start->format('Y-m-d'), $start->copy()->endOfMonth()->format('Y-m-d')];
        $list = fn (array $types) => Document::with('partner')->whereIn('type', $types)->whereIn('status', ['terbuka', 'selesai'])->whereBetween('date', $range)->where('tax_total', '!=', 0)->orderBy('date')->get()
            ->map(fn ($d) => ['id' => $d->id, 'tanggal' => $d->date->format('d/m/Y'), 'nomor' => $d->number, 'mitra' => $d->partner?->name, 'npwp' => $d->partner?->npwp, 'faktur_pajak' => $d->tax_number,
                'dpp' => (str_starts_with($d->type, 'retur') ? -1 : 1) * round($d->dpp * $d->rate, 2), 'ppn' => (str_starts_with($d->type, 'retur') ? -1 : 1) * round($d->tax_total * $d->rate, 2)])->all();
        $out = $list(['faktur_jual', 'retur_jual']);
        $in = $list(['faktur_beli', 'retur_beli']);

        return ['keluaran' => $out, 'masukan' => $in, 'total_keluaran' => array_sum(array_column($out, 'ppn')), 'total_masukan' => array_sum(array_column($in, 'ppn')),
            'kurang_bayar' => round(array_sum(array_column($out, 'ppn')) - array_sum(array_column($in, 'ppn')), 2)];
    }

    /** Rasio keuangan utama. */
    public static function ratios(string $from, string $to): array
    {
        $bs = static::balanceSheet($to);
        $pl = static::income($from, $to);
        $pick = fn (string $section, array $subs) => array_sum(array_map(fn ($r) => in_array($r['sub'], $subs, true) ? $r['nilai'] : 0, $bs['bagian'][$section]));
        $current = $pick('aset', ['kas', 'bank', 'piutang', 'persediaan', 'aset_lancar']);
        $stock = $pick('aset', ['persediaan']);
        $short = $pick('kewajiban', ['hutang', 'kewajiban_lancar']);
        $receivable = $pick('aset', ['piutang']);
        $days = max(1, Carbon::parse($from)->diffInDays($to) + 1);
        $div = fn ($a, $b) => abs($b) > 0.005 ? $a / $b : null;
        $sales = $pl['jumlah']['pendapatan'];

        return [
            ['nama' => 'Rasio lancar', 'nilai' => $div($current, $short), 'format' => 'x', 'arti' => 'Aset lancar dibagi kewajiban lancar. Umumnya sehat di atas 1,5.'],
            ['nama' => 'Rasio cepat', 'nilai' => $div($current - $stock, $short), 'format' => 'x', 'arti' => 'Seperti rasio lancar tanpa persediaan.'],
            ['nama' => 'Hutang terhadap ekuitas', 'nilai' => $div($bs['jumlah']['kewajiban'], $bs['jumlah']['ekuitas']), 'format' => 'x', 'arti' => 'Makin kecil makin aman.'],
            ['nama' => 'Margin laba kotor', 'nilai' => $div($pl['laba_kotor'] * 100, $sales), 'format' => '%', 'arti' => 'Laba kotor dibagi penjualan.'],
            ['nama' => 'Margin laba bersih', 'nilai' => $div($pl['laba_bersih'] * 100, $sales), 'format' => '%', 'arti' => 'Laba bersih dibagi penjualan.'],
            ['nama' => 'Imbal hasil aset (ROA)', 'nilai' => $div($pl['laba_bersih'] * 100, $bs['jumlah']['aset']), 'format' => '%', 'arti' => 'Laba bersih dibagi total aset.'],
            ['nama' => 'Imbal hasil ekuitas (ROE)', 'nilai' => $div($pl['laba_bersih'] * 100, $bs['jumlah']['ekuitas']), 'format' => '%', 'arti' => 'Laba bersih dibagi ekuitas.'],
            ['nama' => 'Hari persediaan', 'nilai' => $div($stock * $days, $pl['jumlah']['hpp']), 'format' => 'hari', 'arti' => 'Berapa lama stok tersimpan sebelum terjual.'],
            ['nama' => 'Hari piutang', 'nilai' => $div($receivable * $days, $sales), 'format' => 'hari', 'arti' => 'Berapa lama pelanggan membayar.'],
        ];
    }

    /** Perkiraan kas ke depan dari jatuh tempo piutang, hutang, gaji, dan langganan. */
    public static function cashForecast(int $weeks = 12): array
    {
        $cash = Account::whereIn('subtype', ['kas', 'bank'])->pluck('id')->all();
        $balance = $cash ? Ledger::balance($cash) : 0;
        $today = now()->startOfDay();
        $in = $out = array_fill(0, $weeks, 0.0);
        $slot = fn ($date) => max(0, (int) floor($today->diffInDays(Carbon::parse($date), false) / 7));
        foreach (Document::whereIn('type', ['faktur_jual', 'faktur_beli'])->where('status', 'terbuka')->get() as $d) {
            $i = $slot($d->due_date ?? $d->date);
            if ($i < $weeks) {
                $left = ($d->total - $d->paid) * $d->rate;
                $d->type === 'faktur_jual' ? $in[$i] += $left : $out[$i] += $left;
            }
        }
        foreach (Subscription::with('lines')->where('status', 'aktif')->get() as $s) {
            for ($d = $s->next_date->copy(); $slot($d) < $weeks; $d->addMonthsNoOverflow(max(1, $s->interval_months))) {
                $in[$slot($d)] += $s->lines->sum(fn ($l) => $l->qty * $l->price);
            }
        }
        $payroll = (float) Employee::where('status', 'aktif')->sum(DB::raw('base_salary + allowance'));
        for ($m = $today->copy()->endOfMonth(); $slot($m) < $weeks; $m = $m->copy()->addDay()->endOfMonth()) {
            $out[$slot($m)] += $payroll;
        }
        $rows = [];
        for ($i = 0; $i < $weeks; $i++) {
            $balance += $in[$i] - $out[$i];
            $rows[] = ['label' => $today->copy()->addWeeks($i)->format('d/m'), 'masuk' => round($in[$i]), 'keluar' => round($out[$i]), 'saldo' => round($balance)];
        }

        return $rows;
    }

    /** Gabungan beberapa perusahaan; akun antar perusahaan (1202 & 2105) dieliminasi. */
    public static function consolidated(Company $parent, string $from, string $to): array
    {
        $companies = collect([$parent])->merge($parent->children()->where('is_active', true)->get());
        $out = ['perusahaan' => $companies->pluck('name', 'id')->all(), 'neraca' => [], 'labarugi' => [], 'eliminasi' => 0.0];
        $skip = [Tenant::setting('accounts.antar_piutang', '1202'), Tenant::setting('accounts.antar_hutang', '2105')];
        foreach ($companies as $c) {
            Tenant::run($c, function () use ($c, $from, $to, &$out, $skip) {
                $rate = $c->base_currency === $c->parent?->base_currency || ! $c->parent ? 1 : PriceService::rate($c->base_currency, $to);
                foreach (static::balanceSheet($to)['bagian'] as $section => $rows) {
                    foreach ($rows as $r) {
                        if (in_array($r['kode'], $skip, true)) {
                            $out['eliminasi'] += ($section === 'aset' ? 1 : -1) * $r['nilai'] * $rate;

                            continue;
                        }
                        $key = $r['kode'] ?: $r['nama'];
                        $out['neraca'][$section][$key] ??= ['kode' => $r['kode'], 'nama' => $r['nama'], 'nilai' => [], 'total' => 0];
                        $out['neraca'][$section][$key]['nilai'][$c->id] = $r['nilai'] * $rate;
                        $out['neraca'][$section][$key]['total'] += $r['nilai'] * $rate;
                    }
                }
                foreach (static::income($from, $to)['bagian'] as $section => $rows) {
                    foreach ($rows as $r) {
                        $out['labarugi'][$section][$r['kode']] ??= ['kode' => $r['kode'], 'nama' => $r['nama'], 'nilai' => [], 'total' => 0];
                        $out['labarugi'][$section][$r['kode']]['nilai'][$c->id] = $r['nilai'] * $rate;
                        $out['labarugi'][$section][$r['kode']]['total'] += $r['nilai'] * $rate;
                    }
                }
            });
        }
        foreach (['neraca', 'labarugi'] as $k) {
            foreach ($out[$k] as &$rows) {
                ksort($rows);
            }
        }

        return $out;
    }
}
