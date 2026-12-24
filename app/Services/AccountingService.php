<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Amortization;
use App\Models\Asset;
use App\Models\AssetDepreciation;
use App\Models\BankStatement;
use App\Models\Document;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Models\LandedCost;
use App\Models\PeriodClosing;
use App\Models\Recurring;
use App\Models\Subscription;
use App\Support\Once;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Pekerjaan berkala bagian keuangan: susut, amortisasi, transaksi berulang, rekonsiliasi, tutup buku. */
class AccountingService
{
    /** Nilai susut satu bulan. */
    public static function monthlyDepreciation(Asset $asset): float
    {
        $left = max(0, $asset->cost - $asset->salvage - $asset->accumulated);
        $amount = $asset->method === 'saldo_menurun'
            ? ($asset->cost - $asset->accumulated) * (2 / max(1, $asset->life_months))
            : ($asset->cost - $asset->salvage) / max(1, $asset->life_months);

        return round(min($left, $amount), 2);
    }

    /** Susutkan semua aset sampai bulan $period (Y-m). Bulan yang terlewat ikut dikejar. */
    public static function depreciate(string $period): int
    {
        $end = Carbon::parse($period.'-01')->endOfMonth();
        $count = 0;
        foreach (Asset::where('status', 'aktif')->get() as $asset) {
            $last = $asset->depreciations()->max('period');
            $month = $last ? Carbon::parse($last.'-01')->addMonth() : $asset->acquired_at->copy()->startOfMonth();
            for (; $month <= $end; $month = $month->copy()->addMonth()) {
                $amount = static::monthlyDepreciation($asset);
                if ($amount <= 0) {
                    $asset->update(['status' => 'habis']);
                    break;
                }
                DB::transaction(function () use ($asset, $month, $amount) {
                    $date = $month->copy()->endOfMonth();
                    $journal = Ledger::post(
                        ['date' => $date, 'type' => 'aset', 'branch_id' => $asset->branch_id, 'description' => 'Penyusutan '.$asset->name.' '.$month->format('m/Y')],
                        [[$asset->expense_account_id ?: 'beban_susut', $amount, 0], [$asset->accum_account_id ?: 'akum_susut', 0, $amount]], $asset,
                    );
                    AssetDepreciation::create(['asset_id' => $asset->id, 'period' => $month->format('Y-m'), 'date' => $date, 'amount' => $amount, 'journal_id' => $journal?->id]);
                    $asset->update(['accumulated' => round($asset->accumulated + $amount, 2)]);
                });
                $count++;
            }
        }

        return $count;
    }

    /** Jual atau hapus aset; selisihnya diakui sebagai laba atau rugi. */
    public static function dispose(Asset $asset, mixed $date, float $value, ?int $cashAccountId): void
    {
        Once::run($asset, function () use ($asset, $date, $value, $cashAccountId) {
            if (! in_array($asset->status, ['aktif', 'habis'], true)) {
                throw new BizException('Aset ini sudah dilepas.');
            }
            DB::transaction(function () use ($asset, $date, $value, $cashAccountId) {
                $book = round($asset->cost - $asset->accumulated, 2);
                $lines = [
                    [$asset->accum_account_id ?: 'akum_susut', $asset->accumulated, 0],
                    [$asset->account_id ?: 'aset_tetap', 0, $asset->cost],
                    ['laba_aset', 0, round($value - $book, 2)],
                ];
                if ($value > 0) {
                    $lines[] = [$cashAccountId ?: throw new BizException('Pilih akun penerima hasil penjualan.'), $value, 0];
                }
                Ledger::post(['date' => $date, 'type' => 'aset', 'description' => 'Pelepasan aset '.$asset->name], $lines, $asset);
                $asset->update(['status' => $value > 0 ? 'dijual' : 'dihapus', 'disposed_at' => $date, 'disposal_value' => $value]);
            });
        });
    }

    public static function amortize(string $period): int
    {
        $end = Carbon::parse($period.'-01')->endOfMonth();
        $count = 0;
        foreach (Amortization::where('status', 'aktif')->get() as $row) {
            while ($row->posted_months < $row->months) {
                $date = $row->start_date->copy()->startOfMonth()->addMonths($row->posted_months)->endOfMonth();
                if ($date > $end) {
                    break;
                }
                $each = round($row->total / $row->months, 2);
                $amount = $row->posted_months === $row->months - 1 ? round($row->total - $each * ($row->months - 1), 2) : $each;
                Once::run($row, function () use ($row, $date, $amount) {
                    if ($date->ne($row->start_date->copy()->startOfMonth()->addMonths($row->posted_months)->endOfMonth())) {
                        return;
                    }
                    Ledger::post(['date' => $date, 'type' => 'amortisasi', 'description' => 'Amortisasi '.$row->name.' '.$date->format('m/Y')],
                        [[$row->expense_account_id, $amount, 0], [$row->balance_account_id, 0, $amount]], $row);
                    $row->update(['posted_months' => $row->posted_months + 1, 'status' => $row->posted_months + 1 >= $row->months ? 'selesai' : 'aktif']);
                });
                $count++;
            }
        }

        return $count;
    }

    /** Terbitkan transaksi berulang dan tagihan langganan yang jatuh tempo. */
    public static function runRecurring(?Carbon $today = null): int
    {
        $today ??= now();
        $count = 0;
        foreach (Recurring::where('is_active', true)->where('next_date', '<=', $today->format('Y-m-d'))->get() as $row) {
            while ($row->is_active && $row->next_date <= $today) {
                Once::run($row, function () use ($row, $today) {
                    if (! $row->is_active || $row->next_date > $today) {
                        return;
                    }
                    $date = $row->next_date->copy();
                    if ($row->kind === 'jurnal') {
                        $source = Journal::with('lines')->find($row->source_id) ?? throw new BizException("Jurnal contoh untuk \"{$row->name}\" tidak ada.");
                        Ledger::post(['date' => $date, 'type' => 'umum', 'description' => $row->name, 'branch_id' => $source->branch_id],
                            $source->lines->map(fn ($l) => [$l->account_id, $l->debit, $l->credit, $l->only(['partner_id', 'cost_center_id', 'project_id', 'description'])])->all());
                    } else {
                        $source = Document::with('lines')->find($row->source_id) ?? throw new BizException("Dokumen contoh untuk \"{$row->name}\" tidak ada.");
                        $doc = static::copyDocument($source, $date);
                        $row->auto_post && DocumentService::submit($doc);
                    }
                    $next = $date->copy()->addMonthsNoOverflow($row->interval_months);
                    $row->update(['next_date' => $next, 'run_count' => $row->run_count + 1, 'is_active' => ! $row->end_date || $next <= $row->end_date]);
                });
                $count++;
            }
        }
        foreach (Subscription::with('lines')->where('status', 'aktif')->where('next_date', '<=', $today->format('Y-m-d'))->get() as $sub) {
            while ($sub->status === 'aktif' && $sub->next_date <= $today) {
                Once::run($sub, function () use ($sub, $today) {
                    if ($sub->status !== 'aktif' || $sub->next_date > $today) {
                        return;
                    }
                    $date = $sub->next_date->copy();
                    $next = $date->copy()->addMonthsNoOverflow($sub->interval_months);
                    $doc = DocumentService::create('faktur_jual', [
                        'partner_id' => $sub->partner_id, 'date' => $date, 'reference' => $sub->name, 'meta' => ['langganan' => $sub->id],
                        'notes' => 'Periode '.$date->format('d/m/Y').' sampai '.$next->copy()->subDay()->format('d/m/Y'),
                    ], $sub->lines->map(fn ($l) => $l->only(['product_id', 'qty', 'price', 'tax_id']) + ['description' => $l->description ?: $l->product?->name])->all());
                    $sub->auto_post && DocumentService::submit($doc);
                    $sub->update(['next_date' => $next, 'run_count' => $sub->run_count + 1, 'status' => $sub->end_date && $next > $sub->end_date ? 'berakhir' : 'aktif']);
                });
                $count++;
            }
        }

        return $count;
    }

    public static function copyDocument(Document $source, mixed $date = null, ?string $type = null): Document
    {
        return DocumentService::create($type ?? $source->type, $source->only([
            'partner_id', 'branch_id', 'warehouse_id', 'currency', 'tax_inclusive', 'discount_amount', 'shipping', 'project_id', 'cost_center_id', 'salesperson_id', 'reference', 'ship_address', 'notes', 'terms', 'update_stock',
        ]) + ['date' => $date ?? now()], $source->lines->map(fn ($l) => $l->only(['product_id', 'description', 'qty', 'unit_id', 'factor', 'price', 'discount', 'tax_id', 'account_id', 'cost_center_id', 'project_id', 'location_id']))->all());
    }

    /** Biaya masuk (ongkir impor, bea) dibagi ke barang di penerimaan. */
    public static function postLandedCost(LandedCost $cost): void
    {
        Once::run($cost, function () use ($cost) {
            if ($cost->status !== 'draft') {
                throw new BizException('Biaya masuk ini sudah diproses.');
            }
            DB::transaction(function () use ($cost) {
                $lines = $cost->receipt->lines()->with('product.category')->get()->filter(fn ($l) => $l->product?->type === 'stok' && $l->cost_total > 0);
                $basis = fn ($l) => match ($cost->method) {
                    'jumlah' => $l->qty * $l->factor,
                    'berat' => $l->qty * $l->factor * (float) $l->product->weight,
                    default => (float) $l->cost_total,
                };
                $total = $lines->sum($basis);
                if ($total <= 0) {
                    throw new BizException('Tidak ada dasar pembagian biaya di penerimaan ini.');
                }
                $journal = [];
                $left = $cost->amount;
                foreach ($lines->values() as $i => $line) {
                    $share = $i === $lines->count() - 1 ? round($left, 2) : round($cost->amount * $basis($line) / $total, 2);
                    $left -= $share;
                    $absorbed = StockService::revalue($line->product, $share, $line->qty * $line->factor, $cost, $cost->date);
                    $journal[] = [StockService::inventoryAccount($line->product), $absorbed, 0];
                    $journal[] = [$line->product->category?->cogs_account_id ?: 'hpp', round($share - $absorbed, 2), 0];
                }
                $journal[] = [$cost->account_id ?: 'hutang', 0, $cost->amount];
                $posted = Ledger::post(['date' => $cost->date, 'type' => 'stok', 'partner_id' => $cost->partner_id, 'description' => 'Biaya masuk '.$cost->number.' '.$cost->description], $journal, $cost);
                $cost->update(['status' => 'selesai', 'journal_id' => $posted?->id]);
            });
        });
    }

    /** Impor mutasi bank dari CSV. Kolom dikenali dari judulnya. */
    public static function importStatement(int $accountId, string $path): array
    {
        $rows = Mt940::is($path) ? Mt940::read($path) : CsvReader::read($path);
        $new = $dup = 0;
        $seen = [];
        foreach ($rows as $row) {
            $amount = CsvReader::number($row['jumlah'] ?? $row['amount'] ?? $row['nominal'] ?? null);
            if ($amount === null) {
                $amount = (CsvReader::number($row['kredit'] ?? $row['credit'] ?? $row['cr'] ?? null) ?? 0) - (CsvReader::number($row['debit'] ?? $row['debet'] ?? $row['db'] ?? null) ?? 0);
            } elseif (preg_match('/^d(b|ebit|ebet)?$/i', trim($row['tipe'] ?? $row['type'] ?? $row['dk'] ?? ''))) {
                $amount = -abs($amount);
            }
            $date = CsvReader::date($row['tanggal'] ?? $row['date'] ?? $row['tgl'] ?? null);
            if (! $date || ! $amount) {
                continue;
            }
            $text = trim($row['keterangan'] ?? $row['description'] ?? $row['uraian'] ?? $row['deskripsi'] ?? '');
            $base = implode('|', [$accountId, $date, $amount, $text, $row['saldo'] ?? $row['balance'] ?? '']);
            $seen[$base] = ($seen[$base] ?? 0) + 1;
            $hash = hash('sha256', $base.'#'.$seen[$base]);
            if (BankStatement::where('hash', $hash)->exists()) {
                $dup++;

                continue;
            }
            BankStatement::create(['account_id' => $accountId, 'date' => $date, 'description' => $text, 'reference' => $row['referensi'] ?? $row['reference'] ?? null, 'amount' => $amount, 'balance' => CsvReader::number($row['saldo'] ?? $row['balance'] ?? null), 'hash' => $hash]);
            $new++;
        }

        return ['baru' => $new, 'ganda' => $dup, 'cocok' => static::autoMatch($accountId)];
    }

    /** Cocokkan otomatis: jumlah sama persis dan tanggal terdekat dalam 5 hari. */
    public static function autoMatch(int $accountId): int
    {
        $count = 0;
        foreach (BankStatement::where('account_id', $accountId)->where('status', 'belum')->orderBy('date')->get() as $st) {
            $line = static::candidates($st)->sortBy(fn ($l) => abs($l->date->diffInDays($st->date)))->first();
            if ($line) {
                static::match($st, $line);
                $count++;
            }
        }

        return $count;
    }

    public static function candidates(BankStatement $st)
    {
        return JournalLine::with('journal')->where('account_id', $st->account_id)->whereNull('bank_statement_id')
            ->where($st->amount > 0 ? 'debit' : 'credit', abs($st->amount))
            ->whereBetween('date', [$st->date->copy()->subDays(5)->format('Y-m-d'), $st->date->copy()->addDays(5)->format('Y-m-d')])
            ->whereHas('journal', fn ($q) => $q->where('status', 'posted')->where('type', '!=', 'balik'))->get();
    }

    public static function match(BankStatement $st, JournalLine $line): void
    {
        DB::transaction(function () use ($st, $line) {
            $st->update(['status' => 'cocok', 'journal_line_id' => $line->id]);
            JournalLine::whereKey($line->id)->update(['bank_statement_id' => $st->id]);
        });
    }

    public static function unmatch(BankStatement $st): void
    {
        JournalLine::whereKey($st->journal_line_id)->update(['bank_statement_id' => null]);
        $st->update(['status' => 'belum', 'journal_line_id' => null]);
    }

    /** Buat jurnal langsung dari baris mutasi (mis. biaya admin, bunga), lalu cocokkan. */
    public static function journalFromStatement(BankStatement $st, int $accountId, ?int $partnerId = null): void
    {
        $value = abs($st->amount);
        $journal = Ledger::post(['date' => $st->date, 'type' => 'kas', 'description' => $st->description, 'partner_id' => $partnerId],
            $st->amount > 0 ? [[$st->account_id, $value, 0], [$accountId, 0, $value]] : [[$accountId, $value, 0], [$st->account_id, 0, $value]]);
        static::match($st, $journal->lines()->where('account_id', $st->account_id)->first());
    }

    /** Tutup buku: laba rugi dipindah ke laba ditahan dan periode dikunci. */
    public static function closeYear(string $from, string $to, string $name): PeriodClosing
    {
        return DB::transaction(function () use ($from, $to, $name) {
            if (PeriodClosing::where('date_from', '<=', $to)->where('date_to', '>=', $from)->exists()) {
                throw new BizException('Periode ini sudah pernah ditutup.');
            }
            $lines = [];
            $profit = 0.0;
            foreach (Account::whereIn('type', ['pendapatan', 'beban'])->where('is_group', false)->get() as $account) {
                $balance = Ledger::balance($account->id, $to, $from);
                if (abs($balance) >= 0.01) {
                    $lines[] = [$account->id, -$balance, 0];
                    $profit -= $balance;
                }
            }
            $lines[] = ['laba_ditahan', 0, $profit];
            $journal = Ledger::post(['date' => $to, 'type' => 'tutup', 'description' => 'Tutup buku '.$name], $lines);
            $closing = PeriodClosing::create(['name' => $name, 'date_from' => $from, 'date_to' => $to, 'journal_id' => $journal?->id, 'user_id' => auth()->id()]);
            Tenant::require()->saveSettings(['lock_date' => max($to, (string) Tenant::setting('lock_date', ''))]);

            return $closing;
        });
    }

    /** Buka lagi periode terakhir yang ditutup. */
    public static function reopen(PeriodClosing $closing): void
    {
        if (PeriodClosing::where('date_to', '>', $closing->date_to->format('Y-m-d'))->exists()) {
            throw new BizException('Buka dulu periode yang lebih baru.');
        }
        DB::transaction(function () use ($closing) {
            $previous = PeriodClosing::whereKeyNot($closing->id)->max('date_to');
            Tenant::require()->saveSettings(['lock_date' => $previous ? substr($previous, 0, 10) : null]);
            Ledger::reverse($closing->journal);
            $closing->delete();
        });
    }

    /** Sesuaikan saldo piutang/hutang/bank mata uang asing ke kurs tanggal tertentu. */
    public static function revalueCurrency(string $currency, float $rate, mixed $date): ?Journal
    {
        $lines = [];
        $net = 0.0;
        foreach (['faktur_jual' => 'piutang', 'faktur_beli' => 'hutang'] as $type => $account) {
            $gain = 0.0;
            foreach (Document::where('type', $type)->where('currency', $currency)->where('status', 'terbuka')->get() as $doc) {
                $gain += round(($doc->total - $doc->paid) * ($rate - $doc->rate), 2);
            }
            $gain = $type === 'faktur_jual' ? $gain : -$gain;
            $lines[] = [$account, $gain, 0];
            $net += $gain;
        }
        $lines[] = ['laba_kurs', 0, $net];
        $journal = Ledger::post(['date' => $date, 'type' => 'kurs', 'description' => "Penyesuaian kurs $currency"], $lines);
        // Dibalik hari berikutnya supaya selisih saat pelunasan tidak dihitung dua kali.
        $journal && Ledger::reverse($journal, Carbon::parse($date)->addDay(), "Balik penyesuaian kurs $currency");

        return $journal;
    }
}
