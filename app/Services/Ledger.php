<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Account;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Support\Rp;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Satu-satunya pintu ke buku besar. Jurnal selalu seimbang dan mengikuti kunci periode. */
class Ledger
{
    public const TYPES = [
        'aset' => 'Aset',
        'kewajiban' => 'Kewajiban',
        'ekuitas' => 'Ekuitas',
        'pendapatan' => 'Pendapatan',
        'beban' => 'Beban',
    ];

    public const SUBTYPES = [
        'kas' => 'Kas', 'bank' => 'Bank', 'piutang' => 'Piutang usaha', 'persediaan' => 'Persediaan',
        'aset_lancar' => 'Aset lancar lain', 'aset_tetap' => 'Aset tetap', 'akum_susut' => 'Akumulasi penyusutan', 'aset_lain' => 'Aset tidak lancar lain',
        'hutang' => 'Hutang usaha', 'kewajiban_lancar' => 'Kewajiban lancar', 'kewajiban_panjang' => 'Kewajiban jangka panjang',
        'ekuitas' => 'Ekuitas', 'pendapatan' => 'Pendapatan usaha', 'pendapatan_lain' => 'Pendapatan lain',
        'hpp' => 'Harga pokok penjualan', 'beban' => 'Beban usaha', 'beban_lain' => 'Beban lain',
    ];

    /** Akun bawaan perusahaan menurut kegunaannya (lihat CompanySetup::DEFAULTS). */
    public static function account(string $role): Account
    {
        $code = Tenant::setting("accounts.$role") ?? (CompanySetup::DEFAULTS[$role] ?? null);
        $account = $code ? Account::where('code', $code)->first() : null;

        return $account ?? static::missing($role, $code) ?? throw new BizException("Akun untuk \"$role\" belum diatur. Buka Pengaturan > Perusahaan > Akun bawaan.");
    }

    /** Akun bawaan yang baru ada di versi ini dibuat sendiri saat pertama kali dipakai. */
    protected static function missing(string $role, ?string $code): ?Account
    {
        $row = $code === (CompanySetup::DEFAULTS[$role] ?? null) ? collect(CompanySetup::CHART)->firstWhere(0, $code) : null;

        return $row ? Account::create(['code' => $code, 'name' => $row[1], 'type' => $row[2], 'subtype' => $row[3], 'is_group' => false, 'parent_id' => Account::where('code', $code[0].'000')->value('id')]) : null;
    }

    public static function assertOpen(mixed $date): void
    {
        $date = Carbon::parse($date)->format('Y-m-d');
        $lock = Tenant::setting('lock_date');
        if ($lock && $date <= $lock) {
            throw new BizException('Periode sampai '.Carbon::parse($lock)->format('d/m/Y').' sudah dikunci. Pakai tanggal sesudahnya atau minta bagian keuangan membuka kunci.');
        }
    }

    /**
     * Catat jurnal. Tiap baris: [akun, debit, kredit, tambahan?].
     * akun boleh berupa id, objek Account, atau nama kegunaan (mis. "piutang").
     */
    public static function post(array $attrs, array $lines, ?Model $source = null): ?Journal
    {
        $date = Carbon::parse($attrs['date'] ?? now())->format('Y-m-d');
        static::assertOpen($date);

        $rows = [];
        $diff = 0.0;
        foreach ($lines as $line) {
            [$account, $debit, $credit] = [$line[0], round((float) ($line[1] ?? 0), 2), round((float) ($line[2] ?? 0), 2)];
            $extra = $line[3] ?? [];
            // Nilai minus berarti pindah sisi.
            if ($debit < 0) {
                $credit -= $debit;
                $debit = 0;
            }
            if ($credit < 0) {
                $debit -= $credit;
                $credit = 0;
            }
            if ($debit == 0 && $credit == 0) {
                continue;
            }
            $id = match (true) {
                $account instanceof Account => $account->id,
                is_numeric($account) => (int) $account,
                is_string($account) => static::account($account)->id,
                default => throw new BizException('Ada baris jurnal tanpa akun.'),
            };
            $rows[] = ['account_id' => $id, 'debit' => $debit, 'credit' => $credit] + $extra;
            $diff += $debit - $credit;
        }
        if (! $rows) {
            return null;
        }
        $diff = round($diff, 2);
        if (abs($diff) > 0 && abs($diff) <= 5 && ($attrs['type'] ?? 'umum') !== 'umum') {
            $rows[] = ['account_id' => static::account('pembulatan')->id, 'debit' => $diff < 0 ? -$diff : 0, 'credit' => $diff > 0 ? $diff : 0, 'description' => 'Pembulatan'];
            $diff = 0.0;
        }
        if (abs($diff) >= 0.01) {
            throw new BizException('Jurnal tidak seimbang, selisih '.Rp::f($diff).'.');
        }

        return DB::transaction(function () use ($attrs, $rows, $date, $source) {
            $journal = Journal::create([
                'date' => $date,
                'type' => $attrs['type'] ?? 'umum',
                'description' => $attrs['description'] ?? null,
                'branch_id' => $attrs['branch_id'] ?? null,
                'reversal_of' => $attrs['reversal_of'] ?? null,
                'user_id' => auth()->id(),
                'source_type' => $source ? $source::class : null,
                'source_id' => $source?->getKey(),
                'status' => 'posted',
            ]);
            $now = now();
            $common = [
                'journal_id' => $journal->id, 'company_id' => $journal->company_id, 'date' => $date,
                'partner_id' => $attrs['partner_id'] ?? null, 'branch_id' => $attrs['branch_id'] ?? null,
                'cost_center_id' => $attrs['cost_center_id'] ?? null, 'project_id' => $attrs['project_id'] ?? null,
                'description' => $attrs['description'] ?? null, 'currency' => $attrs['currency'] ?? null, 'fc_amount' => null,
                'created_at' => $now, 'updated_at' => $now,
            ];
            JournalLine::insert(array_map(function ($row) use ($common) {
                $row = array_filter($row, fn ($v) => $v !== null) + $common;
                $row['description'] = mb_substr((string) $row['description'], 0, 250) ?: null;
                ksort($row);

                return $row;
            }, $rows));

            return $journal;
        });
    }

    /** Batalkan pengaruh jurnal dengan jurnal balik; riwayat aslinya tetap ada. */
    public static function reverse(?Journal $journal, mixed $date = null, ?string $why = null): ?Journal
    {
        if (! $journal || $journal->status === 'dibalik') {
            return null;
        }
        $lines = $journal->lines->map(fn ($l) => [$l->account_id, $l->credit, $l->debit, [
            'partner_id' => $l->partner_id, 'branch_id' => $l->branch_id, 'cost_center_id' => $l->cost_center_id,
            'project_id' => $l->project_id, 'description' => $l->description, 'currency' => $l->currency,
            'fc_amount' => $l->fc_amount === null ? null : -$l->fc_amount,
        ]])->all();
        $reversal = static::post([
            'date' => $date ?? $journal->date, 'type' => 'balik', 'branch_id' => $journal->branch_id,
            'description' => $why ?? 'Pembatalan '.$journal->number, 'reversal_of' => $journal->id,
        ], $lines, $journal->source);
        $journal->update(['status' => 'dibalik']);

        return $reversal;
    }

    /** Saldo akun (debit - kredit) sampai atau di antara tanggal. */
    public static function balance(int|array $accountIds, ?string $to = null, ?string $from = null, array $where = []): float
    {
        return round((float) JournalLine::whereIn('account_id', (array) $accountIds)
            ->when($from, fn ($q) => $q->where('date', '>=', $from))
            ->when($to, fn ($q) => $q->where('date', '<=', $to))
            ->when($where, fn ($q) => $q->where($where))
            ->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) AS saldo')->value('saldo'), 2);
    }
}
