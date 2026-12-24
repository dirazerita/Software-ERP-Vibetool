<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\AccountingBook;
use App\Models\Asset;
use App\Models\BookEntry;
use App\Models\BookEntryLine;
use App\Models\JournalLine;
use App\Models\Lease;
use App\Support\Rp;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Beberapa standar akuntansi sekaligus. Buku utama tetap satu; tiap standar lain hanya menyimpan penyesuaiannya
 * (penyusutan, sewa, cadangan piutang, dan yang ditulis sendiri), jadi transaksi harian cukup dicatat sekali.
 */
class BookService
{
    public const STANDARDS = ['psak' => 'SAK Indonesia (PSAK)', 'ifrs' => 'IFRS', 'sak_ep' => 'SAK Entitas Privat', 'emkm' => 'SAK EMKM', 'fiskal' => 'Fiskal (pajak)', 'lain' => 'Lainnya'];

    public const KINDS = ['manual' => 'Ditulis sendiri', 'susut' => 'Penyusutan aset', 'sewa' => 'Sewa jangka panjang', 'piutang' => 'Cadangan piutang'];

    /** Kelompok harta berwujud untuk pajak: nama, umur (bulan), tarif garis lurus, tarif saldo menurun. */
    public const TAX_GROUPS = [
        'kel1' => ['Kelompok 1 (4 tahun)', 48, 0.25, 0.5], 'kel2' => ['Kelompok 2 (8 tahun)', 96, 0.125, 0.25], 'kel3' => ['Kelompok 3 (16 tahun)', 192, 0.0625, 0.125], 'kel4' => ['Kelompok 4 (20 tahun)', 240, 0.05, 0.1],
        'permanen' => ['Bangunan permanen (20 tahun)', 240, 0.05, null], 'tidak_permanen' => ['Bangunan tidak permanen (10 tahun)', 120, 0.1, null],
    ];

    public static function taxGroups(): array
    {
        return array_map(fn ($g) => $g[0], self::TAX_GROUPS);
    }

    public static function options(): array
    {
        return AccountingBook::where('is_active', true)->orderBy('code')->pluck('name', 'id')->all();
    }

    public static function defaults(): int
    {
        $ecl = [['umur' => 'belum', 'persen' => 0.5], ['umur' => 'h30', 'persen' => 2], ['umur' => 'h60', 'persen' => 10], ['umur' => 'h90', 'persen' => 25], ['umur' => 'lebih', 'persen' => 50]];
        $rows = [
            ['PSAK', 'PSAK / IFRS', 'psak', $ecl, true, 'Untuk laporan yang mengikuti PSAK penuh, termasuk sewa (PSAK 116) dan cadangan kerugian piutang (PSAK 109). Sesuaikan persentasenya dengan pengalaman Anda.'],
            ['EP', 'SAK Entitas Privat', 'sak_ep', null, false, 'Untuk perusahaan tanpa akuntabilitas publik, berlaku sejak 1 Januari 2025.'],
            ['EMKM', 'SAK EMKM', 'emkm', null, false, 'Laporan sederhana untuk usaha mikro, kecil, dan menengah.'],
            ['FISKAL', 'Fiskal', 'fiskal', null, false, 'Penyusutan mengikuti kelompok harta pajak. Isi kelompoknya di tiap aset.'],
        ];
        foreach ($rows as [$code, $name, $std, $e, $lease, $note]) {
            AccountingBook::firstOrCreate(['code' => $code], ['name' => $name, 'standard' => $std, 'ecl' => $e, 'use_leases' => $lease, 'notes' => $note]);
        }

        return count($rows);
    }

    public static function assertBalanced(BookEntry $e): void
    {
        $e->load('lines');
        if ($e->lines->count() < 2 || abs($e->lines->sum('debit') - $e->lines->sum('credit')) >= 0.01) {
            throw new BizException('Penyesuaian harus seimbang dan punya paling sedikit dua akun.');
        }
        Ledger::assertOpen($e->date);
        $e->update(['user_id' => $e->user_id ?: auth()->id()]);
    }

    /** Mutasi penyesuaian per akun, untuk digabung dengan buku utama di laporan. */
    public static function movements(int $book, ?string $from, string $to): Collection
    {
        return DB::table('book_entry_lines as l')->join('book_entries as e', 'e.id', '=', 'l.book_entry_id')->where('e.company_id', Tenant::id())->where('e.accounting_book_id', $book)
            ->where('e.date', '<=', $to)->when($from, fn ($q) => $q->where('e.date', '>=', $from))
            ->groupBy('l.account_id')->selectRaw('l.account_id, COALESCE(SUM(l.debit),0) debit, COALESCE(SUM(l.credit),0) credit')->get()->keyBy('account_id');
    }

    /** Akumulasi penyusutan menurut aturan tertentu setelah $n bulan. Dihitung sekali untuk seluruh umur. */
    public static function schedule(float $cost, float $salvage, int $months, string $method, bool $tax = false): array
    {
        $out = [0 => 0.0];
        $months = max(1, $months);
        if ($method !== 'saldo_menurun') {
            for ($i = 1; $i <= $months; $i++) {
                $out[$i] = round(($cost - $salvage) * $i / $months, 2);
            }

            return $out;
        }
        $sum = 0.0;
        $year = 0.0;
        for ($i = 1; $i <= $months; $i++) {
            if (($i - 1) % 12 === 0) {
                $left = $cost - $sum;
                // Pajak: tarif dua kali garis lurus dari nilai awal tahun, sisanya habis di tahun terakhir.
                $year = $tax && $i > $months - 12 ? $left - $salvage : min($left - $salvage, $left * 24 / $months);
            }
            $sum = min($cost - $salvage, $sum + $year / 12);
            $out[$i] = round($i === $months ? $cost - $salvage : $sum, 2);
        }

        return $out;
    }

    protected static function rule(AccountingBook $b, Asset $a): ?array
    {
        if ($b->standard === 'fiskal') {
            $g = self::TAX_GROUPS[$a->tax_group] ?? null;

            return $g ? static::schedule($a->cost, 0, $g[1], $g[3] === null ? 'garis_lurus' : (Tenant::setting('tax.declining') ? 'saldo_menurun' : 'garis_lurus'), true) : null;
        }
        $rules = collect($b->asset_rules ?? []);
        $r = $rules->first(fn ($r) => filled($r['kategori'] ?? null) && strcasecmp(trim($r['kategori']), (string) $a->category) === 0) ?? $rules->first(fn ($r) => blank($r['kategori'] ?? null));

        return $r ? static::schedule($a->cost, round($a->cost * ((float) ($r['residu'] ?? 0)) / 100, 2), (int) $r['bulan'], $r['metode']) : null;
    }

    protected static function months(Carbon $from, Carbon $to): int
    {
        return ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
    }

    /**
     * Hitung penyesuaian otomatis sampai akhir bulan $period (Y-m). Menjalankan ulang tidak menggandakan:
     * yang dibukukan hanya selisih antara saldo seharusnya dan yang sudah tercatat.
     */
    public static function sync(AccountingBook $b, string $period): int
    {
        $end = Carbon::parse($period.'-01')->endOfMonth();
        if ($end > now()->endOfMonth()) {
            throw new BizException('Bulan yang akan datang belum bisa dihitung.');
        }
        $assets = Asset::with('depreciations')->get()->map(fn ($a) => ['a' => $a, 'susun' => static::rule($b, $a), 'buku' => $a->depreciations->sortBy('period')->pluck('amount', 'period')])->filter(fn ($x) => $x['susun']);
        $leases = $b->use_leases ? Lease::all()->map(fn ($l) => ['l' => $l, 'susun' => static::lease($l)]) : collect();
        $starts = $assets->map(fn ($x) => $x['a']->acquired_at)->merge($leases->map(fn ($x) => $x['l']->starts_at));
        $month = ($starts->min() ?? $end)->copy()->startOfMonth();
        $lock = Tenant::setting('lock_date');

        return DB::transaction(function () use ($b, $assets, $leases, $month, $end, $lock) {
            $have = [];
            foreach (['susut', 'sewa', 'piutang'] as $kind) {
                $have[$kind] = DB::table('book_entry_lines as l')->join('book_entries as e', 'e.id', '=', 'l.book_entry_id')->where('e.accounting_book_id', $b->id)->where('e.kind', $kind)->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.debit - l.credit) v')->pluck('v', 'account_id')->map(fn ($v) => (float) $v)->all();
            }
            $n = 0;
            $last = $b->synced_to ? Carbon::parse($b->synced_to.'-01')->endOfMonth() : null;
            for (; $month <= $end; $month = $month->copy()->addMonth()) {
                $at = $month->copy()->endOfMonth();
                // Bulan yang sudah dihitung atau dikunci tidak diubah; selisihnya masuk ke bulan berikutnya.
                if (($last && $at <= $last && $at->format('Y-m') !== $end->format('Y-m')) || ($lock && $at->format('Y-m-d') <= $lock)) {
                    continue;
                }
                $n += static::settle($b, 'susut', $at, static::assetTargets($assets, $at), $have['susut']);
                $b->use_leases && $n += static::settle($b, 'sewa', $at, static::leaseTargets($leases, $at), $have['sewa']);
            }
            $b->ecl && $n += static::settle($b, 'piutang', $end, static::eclTargets($b, $end), $have['piutang']);
            (! $b->synced_to || $end->format('Y-m') > $b->synced_to) && $b->update(['synced_to' => $end->format('Y-m')]);

            return $n;
        });
    }

    /** Bukukan selisih antara saldo tujuan (debit positif) dan yang sudah tercatat. */
    protected static function settle(AccountingBook $b, string $kind, Carbon $at, array $want, array &$have): int
    {
        $lines = [];
        foreach (array_keys($want + $have) as $id) {
            $diff = round(($want[$id] ?? 0) - ($have[$id] ?? 0), 2);
            abs($diff) >= 0.01 && $lines[$id] = $diff;
        }
        if (! $lines) {
            return 0;
        }
        $gap = round(array_sum($lines), 2);
        if (abs($gap) >= 0.01) {
            throw new BizException('Penyesuaian '.self::KINDS[$kind].' tidak seimbang, selisih '.Rp::f($gap).'.');
        }
        $e = BookEntry::create(['accounting_book_id' => $b->id, 'date' => $at->format('Y-m-d'), 'kind' => $kind, 'description' => self::KINDS[$kind].' '.$at->format('m/Y'), 'user_id' => auth()->id()]);
        foreach ($lines as $id => $v) {
            $e->lines()->create(['account_id' => $id, 'debit' => max(0, $v), 'credit' => max(0, -$v)]);
        }
        $have = array_filter($want, fn ($v) => abs($v) >= 0.005);

        return 1;
    }

    protected static function assetTargets(Collection $assets, Carbon $at): array
    {
        $out = [];
        $period = $at->format('Y-m');
        $role = fn (string $r) => static::$ids[Tenant::id().$r] ??= Ledger::account($r)->id;
        foreach ($assets as ['a' => $a, 'susun' => $plan, 'buku' => $main]) {
            if ($a->acquired_at > $at) {
                continue;
            }
            $gone = $a->disposed_at && $a->disposed_at <= $at;
            $n = static::months($a->acquired_at, $gone ? $a->disposed_at : $at);
            $want = $plan[min($n, array_key_last($plan))];
            $diff = round($want - $main->filter(fn ($v, $p) => $p <= $period)->sum(), 2);
            $expense = $a->expense_account_id ?: $role('beban_susut');
            $out[$expense] = ($out[$expense] ?? 0) + $diff;
            // Setelah dilepas, selisih nilai bukunya menjadi selisih laba pelepasan.
            $other = $gone ? $role('laba_aset') : ($a->accum_account_id ?: $role('akum_susut'));
            $out[$other] = ($out[$other] ?? 0) - $diff;
        }

        return array_map(fn ($v) => round($v, 2), $out);
    }

    /** Jadwal PSAK 116: nilai kini pembayaran, bunga, dan penyusutan aset hak guna per bulan. */
    public static function lease(Lease $l): array
    {
        $r = $l->rate / 1200;
        $n = max(1, (int) $l->months);
        // Sewa dibayar di awal bulan.
        $pv = $r > 0 ? $l->payment * (1 - (1 + $r) ** -$n) / $r * (1 + $r) : $l->payment * $n;
        $asset = round($pv + $l->initial_cost, 2);
        $left = round($pv, 2);
        $rows = [];
        $interest = $paid = 0.0;
        for ($i = 1; $i <= $n; $i++) {
            $left -= $l->payment;
            $bunga = $i === $n ? -$left : round($left * $r, 2);
            $left = round($left + $bunga, 2);
            $interest += $bunga;
            $paid += $l->payment;
            $rows[$i] = ['sewa' => round($paid, 2), 'bunga' => round($interest, 2), 'susut' => round($asset * $i / $n, 2), 'sisa' => abs($left) < 0.05 ? 0.0 : $left];
        }

        return ['aset' => $asset, 'awal' => round($pv, 2), 'baris' => $rows];
    }

    protected static function leaseTargets(Collection $leases, Carbon $at): array
    {
        $out = [];
        $role = fn (string $r) => static::$ids[Tenant::id().$r] ??= Ledger::account($r)->id;
        $add = function (int $id, float $v) use (&$out) {
            $out[$id] = ($out[$id] ?? 0) + $v;
        };
        foreach ($leases as ['l' => $l, 'susun' => $p]) {
            if ($l->starts_at > $at) {
                continue;
            }
            $gone = $l->ended_at && $l->ended_at <= $at;
            $n = static::months($l->starts_at, $gone ? $l->ended_at : $at);
            $row = $p['baris'][min($n, count($p['baris']))];
            $rent = $l->expense_account_id ?: $role('beban_sewa');
            $add($rent, -$row['sewa'] - $l->initial_cost);
            $add($role('beban_bunga'), $row['bunga']);
            $add($role('beban_susut_hak_guna'), $row['susut']);
            $done = $gone || $n >= count($p['baris']);
            if ($done) {
                // Selesai atau diputus: aset dan liabilitasnya dihapus, selisihnya ke laba pelepasan.
                $add($role('laba_aset'), round($p['aset'] - $row['susut'] - $row['sisa'], 2));
            } else {
                $add($role('aset_hak_guna'), $p['aset']);
                $add($role('susut_hak_guna'), -$row['susut']);
                $add($role('liabilitas_sewa'), -$row['sisa']);
            }
        }

        return array_map(fn ($v) => round($v, 2), $out);
    }

    /** Matriks provisi: persentase kerugian per umur piutang. */
    protected static function eclTargets(AccountingBook $b, Carbon $at): array
    {
        $rate = collect($b->ecl)->pluck('persen', 'umur');
        $sum = 0.0;
        foreach (FinancialReports::aging('faktur_jual', $at->format('Y-m-d')) as $row) {
            foreach ($rate as $bucket => $pct) {
                $sum += max(0, $row[$bucket] ?? 0) * (float) $pct / 100;
            }
        }
        $sum = round($sum, 2);

        return [Ledger::account('beban_piutang')->id => $sum, Ledger::account('cadangan_piutang')->id => -$sum];
    }

    /** @var array<string, int> */
    protected static array $ids = [];

    public static function flush(): void
    {
        static::$ids = [];
    }

    public static function rebuild(AccountingBook $b): int
    {
        $to = $b->synced_to ?: throw new BizException('Buku ini belum pernah dihitung.');
        $lock = Tenant::setting('lock_date');

        return DB::transaction(function () use ($b, $to, $lock) {
            $old = BookEntry::where('accounting_book_id', $b->id)->where('kind', '!=', 'manual')->when($lock, fn ($q) => $q->where('date', '>', $lock));
            BookEntryLine::whereIn('book_entry_id', (clone $old)->select('id'))->delete();
            $old->delete();
            $b->update(['synced_to' => null]);

            return static::sync($b, $to);
        });
    }

    public static function syncAll(): int
    {
        return AccountingBook::where('is_active', true)->whereNotNull('synced_to')->get()->sum(fn ($b) => static::sync($b, now()->subMonthNoOverflow()->format('Y-m')));
    }

    /** Ringkasan semua buku berdampingan. */
    public static function compare(string $from, string $to): array
    {
        $out = [];
        foreach ([null => 'Buku utama'] + static::options() as $id => $name) {
            $f = ['book_id' => $id ?: null];
            $pl = FinancialReports::income($from, $to, $f);
            $bs = FinancialReports::balanceSheet($to, $f);
            $out[] = ['id' => $id ?: null, 'nama' => $name, 'pendapatan' => $pl['jumlah']['pendapatan'], 'laba_usaha' => $pl['laba_usaha'], 'laba_bersih' => $pl['laba_bersih'], 'aset' => $bs['jumlah']['aset'], 'kewajiban' => $bs['jumlah']['kewajiban'], 'ekuitas' => $bs['jumlah']['ekuitas'], 'seimbang' => $bs['seimbang']];
        }

        return $out;
    }

    /**
     * Dari laba komersial ke pajak penghasilan badan: koreksi beda tetap, beda waktu, kompensasi rugi, dan fasilitas pasal 31E.
     */
    public static function fiscal(int $year): array
    {
        [$from, $to] = [$year.'-01-01', $year.'-12-31'];
        $pl = FinancialReports::income($from, $to);
        $tax = Ledger::account('beban_pajak')->id;
        $rows = collect($pl['bagian'])->flatten(1);
        $expense = (float) $rows->where('id', $tax)->sum('nilai');
        $before = round($pl['laba_bersih'] + $expense, 2);
        $rule = Account::whereNotNull('tax_rule')->pluck('tax_rule', 'id');
        $income = Account::where('type', 'pendapatan')->pluck('id')->flip();
        $fixed = [];
        foreach ($rows as $r) {
            $kind = $rule[$r['id']] ?? null;
            if (! $kind || $r['id'] === $tax) {
                continue;
            }
            $part = $kind === 'setengah' ? 0.5 : 1;
            $fixed[] = ['id' => $r['id'], 'nama' => $r['kode'].' '.$r['nama'], 'nilai' => round((isset($income[$r['id']]) ? -1 : 1) * $r['nilai'] * $part, 2)];
        }
        $book = AccountingBook::where('standard', 'fiskal')->where('is_active', true)->orderBy('id')->first();
        $effect = fn (?string $a, string $b) => $book ? -round((float) static::movements($book->id, $a, $b)->only(static::nominal())->sum(fn ($m) => $m->debit - $m->credit), 2) : 0.0;
        $time = $effect($from, $to);
        $profit = round($before + array_sum(array_column($fixed, 'nilai')) + $time, 2);
        $loss = max(0, (float) Tenant::setting("tax.loss_$year", 0));
        $used = min($loss, max(0, $profit));
        $base = floor(max(0, $profit - $used) / 1000) * 1000;
        $sales = $pl['jumlah']['pendapatan'] + $pl['jumlah']['pendapatan_lain'];
        $rate = (float) Tenant::setting('tax.rate', 22) / 100;
        // Pasal 31E: tarif separuh untuk bagian laba dari peredaran bruto sampai Rp4,8 miliar.
        $half = $sales > 0 && $sales <= 50000000000 ? $base * min(1, 4800000000 / $sales) : 0;
        $due = $sales <= 0 ? 0.0 : round($half * $rate / 2 + ($base - $half) * $rate);
        $paid = max(0, round(Ledger::balance(Ledger::account('pph_dimuka')->id, $to, $from), 2));
        $gap = $effect(null, $to);

        return ['tahun' => $year, 'sebelum_pajak' => $before, 'beda_tetap' => $fixed, 'beda_waktu' => $time, 'buku' => $book, 'laba_fiskal' => $profit, 'rugi' => $loss, 'rugi_dipakai' => $used, 'pkp' => $base, 'omzet' => $sales, 'fasilitas' => round($half), 'tarif' => $rate * 100,
            'pph' => $due, 'kredit' => $paid, 'kurang' => round($due - $paid, 2), 'sudah_dicatat' => round($expense, 2), 'tangguhan' => round($gap * $rate, 2)];
    }

    /** Akun laba rugi. */
    protected static function nominal(): array
    {
        return Account::whereIn('type', ['pendapatan', 'beban'])->pluck('id')->all();
    }

    /** Catat pajak kini dan tangguhan di buku utama. Menjalankan ulang hanya mencatat selisihnya. */
    public static function postTax(int $year): string
    {
        return DB::transaction(function () use ($year) {
            $f = static::fiscal($year);
            $to = min($year.'-12-31', now()->format('Y-m-d'));
            $from = $year.'-01-01';
            $posted = (float) JournalLine::where('account_id', Ledger::account('hutang_pph_badan')->id)->whereBetween('date', [$from, $to])->whereHas('journal', fn ($q) => $q->where('type', 'pajak'))->selectRaw('COALESCE(SUM(credit - debit),0) v')->value('v');
            $now = round($f['pph'] - $posted, 2);
            // Beda waktu positif (laba fiskal lebih besar) menghasilkan aset pajak tangguhan.
            $deferred = round($f['tangguhan'] - Ledger::balance(Ledger::account('pajak_tangguhan')->id, $to), 2);
            if (abs($now) < 1 && abs($deferred) < 1) {
                throw new BizException('Pajak tahun ini sudah tercatat sesuai hitungan.');
            }
            $j = Ledger::post(['date' => $to, 'type' => 'pajak', 'description' => 'Pajak penghasilan badan '.$year], [
                ['beban_pajak', $now - $deferred, 0], ['hutang_pph_badan', 0, $now], ['pajak_tangguhan', $deferred, 0],
            ]);

            return 'Jurnal pajak '.$j->number.' dicatat.';
        });
    }
}
