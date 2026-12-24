<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\ExpenseClaim;
use App\Models\PaymentBatch;
use App\Models\PaymentBatchItem;
use App\Models\PayrollRun;
use App\Models\Role;
use App\Support\Once;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Pembayaran massal: kumpulkan tujuan, disetujui orang lain, dikirim lewat API bank atau berkas, lalu dicatat di buku. */
class PaymentBatchService
{
    public const ITEM = ['siap' => 'Siap', 'dikirim' => 'Sedang dikirim', 'periksa' => 'Menunggu bank', 'berhasil' => 'Berhasil', 'gagal' => 'Gagal'];

    /** Yang belum dibayar dan belum masuk pembayaran massal lain. */
    protected static function busy(string $column): Collection
    {
        return PaymentBatchItem::whereNotNull($column)->whereNotIn('status', ['gagal'])->whereHas('paymentBatch', fn ($q) => $q->where('status', '!=', 'batal'))->pluck($column);
    }

    public static function bills(?string $until = null): Collection
    {
        return Document::with('partner')->where('type', 'faktur_beli')->where('status', 'terbuka')->where('currency', 'IDR')->whereNotIn('id', static::busy('document_id'))
            ->when($until, fn ($q) => $q->where(fn ($q) => $q->whereNull('due_date')->orWhere('due_date', '<=', $until)))->orderBy('due_date')->limit(500)->get();
    }

    protected static function editable(PaymentBatch $b): void
    {
        if ($b->status !== 'draft') {
            throw new BizException('Daftar ini sudah diajukan. Tarik kembali dulu bila ingin mengubahnya.');
        }
    }

    protected static function total(PaymentBatch $b): void
    {
        $b->update(['total' => round((float) $b->items()->sum('amount'), 2), 'count' => $b->items()->count()]);
    }

    public static function addBills(PaymentBatch $b, array $ids): int
    {
        static::editable($b);

        return DB::transaction(function () use ($b, $ids) {
            $n = 0;
            foreach (static::bills()->whereIn('id', array_map('intval', $ids)) as $d) {
                $p = $d->partner;
                $b->items()->create(['kind' => 'faktur', 'document_id' => $d->id, 'partner_id' => $p?->id, 'name' => $p?->name ?? $d->number, 'bank_code' => $p?->bank_code, 'bank_number' => $p?->bank_number, 'bank_holder' => $p?->bank_holder ?: $p?->name, 'amount' => round($d->total - $d->paid, 2), 'remark' => $d->number]);
                $n++;
            }
            static::total($b);

            return $n;
        });
    }

    public static function addPayroll(PaymentBatch $b, PayrollRun $run): int
    {
        static::editable($b);
        if ($run->status !== 'posted') {
            throw new BizException('Posting dulu penggajian ini, dan pastikan belum dibayar.');
        }

        return DB::transaction(function () use ($b, $run) {
            $busy = static::busy('payslip_id')->all();
            $n = 0;
            foreach ($run->payslips()->with('employee')->get() as $s) {
                if ($s->net <= 0 || in_array($s->id, $busy)) {
                    continue;
                }
                $e = $s->employee;
                $b->items()->create(['kind' => 'gaji', 'payslip_id' => $s->id, 'name' => $e->name, 'bank_code' => $e->bank_code ?: BankSnapService::code($e->bank_name), 'bank_number' => $e->bank_number, 'bank_holder' => $e->bank_holder ?: $e->name, 'amount' => $s->net, 'remark' => $run->name]);
                $n++;
            }
            static::total($b);

            return $n;
        });
    }

    public static function addClaims(PaymentBatch $b): int
    {
        static::editable($b);

        return DB::transaction(function () use ($b) {
            $n = 0;
            foreach (ExpenseClaim::with('employee')->where('status', 'disetujui')->whereNotIn('id', static::busy('expense_claim_id'))->get() as $c) {
                $e = $c->employee;
                $b->items()->create(['kind' => 'klaim', 'expense_claim_id' => $c->id, 'name' => $e->name, 'bank_code' => $e->bank_code ?: BankSnapService::code($e->bank_name), 'bank_number' => $e->bank_number, 'bank_holder' => $e->bank_holder ?: $e->name, 'amount' => $c->total, 'remark' => $c->number]);
                $n++;
            }
            static::total($b);

            return $n;
        });
    }

    /** Tujuan bebas; akunnya menentukan pencatatan. */
    public static function addOther(PaymentBatch $b, array $d): void
    {
        static::editable($b);
        if (($d['amount'] ?? 0) <= 0) {
            throw new BizException('Isi jumlahnya.');
        }
        $b->items()->create(['kind' => 'lain', 'name' => $d['bank_holder']] + collect($d)->only(['account_id', 'bank_code', 'bank_number', 'bank_holder', 'amount', 'remark'])->all());
        static::total($b);
    }

    public static function remove(PaymentBatch $b, int $itemId): void
    {
        static::editable($b);
        $b->items()->whereKey($itemId)->delete();
        static::total($b);
    }

    /** Rekening tujuan yang diperbaiki di sini juga tersimpan di data pemasok atau karyawannya. */
    public static function fixAccount(PaymentBatch $b, int $itemId, array $d): void
    {
        static::editable($b);
        $i = $b->items()->findOrFail($itemId);
        $row = ['bank_code' => $d['bank_code'], 'bank_number' => preg_replace('/\D/', '', (string) $d['bank_number']), 'bank_holder' => $d['bank_holder']];
        $i->update($row + ['checked_name' => null]);
        $i->partner?->update($row);
        ($i->payslip?->employee ?? $i->expenseClaim?->employee)?->update($row + ['bank_name' => BankSnapService::CODES[$d['bank_code']] ?? $d['bank_code']]);
    }

    /** Cocokkan nama pemilik rekening di bank dengan yang tersimpan. */
    public static function checkNames(PaymentBatch $b): array
    {
        $c = $b->bankConnection ?? throw new BizException('Pilih sambungan API bank dulu.');
        $wrong = [];
        foreach ($b->items()->whereNull('checked_name')->get() as $i) {
            if ($i->bank_code && $i->bank_number) {
                $name = BankSnapService::holder($c, $i->bank_code, $i->bank_number);
                $i->update(['checked_name' => $name]);
                static::similar($name, (string) $i->bank_holder) || $wrong[] = $i->name.' ('.$name.')';
            }
        }

        return $wrong;
    }

    public static function similar(string $a, string $b): bool
    {
        $words = fn ($s) => array_values(array_diff(preg_split('/\W+/', strtoupper($s), -1, PREG_SPLIT_NO_EMPTY), ['PT', 'CV', 'UD', 'TBK', 'BPK', 'IBU', 'SDR', 'SDRI']));
        [$x, $y] = [$words($a), $words($b)];

        return $x && $y && count(array_intersect($x, $y)) >= min(count($x), count($y), 2);
    }

    public static function problems(PaymentBatch $b): array
    {
        $out = [];
        foreach ($b->items as $i) {
            (! $i->bank_code || ! $i->bank_number) && $out[] = $i->name.' belum punya kode bank atau nomor rekening.';
            $i->amount <= 0 && $out[] = $i->name.' jumlahnya nol.';
        }

        return $out;
    }

    public static function submit(PaymentBatch $b): void
    {
        static::editable($b);
        if ($b->items()->doesntExist()) {
            throw new BizException('Tambahkan tujuan pembayarannya dulu.');
        }
        if ($p = static::problems($b)) {
            throw new BizException(implode(' ', array_slice($p, 0, 5)));
        }
        if ($b->bankConnection && $b->bankConnection->account_id !== $b->account_id) {
            throw new BizException('Sambungan bank yang dipilih untuk rekening lain.');
        }
        static::total($b);
        $b->update(['status' => 'menunggu']);
        $roles = Role::all()->filter(fn ($r) => array_intersect($r->permissions ?? [], ['*', 'akuntansi.*', 'akuntansi.setujui']))->pluck('id');
        Notification::make()->title('Pembayaran massal menunggu persetujuan')->body($b->number.', '.Rp::f($b->total).' ke '.$b->count.' tujuan.')->warning()->sendToDatabase(Tenant::require()->users()->wherePivotIn('role_id', $roles)->where('users.id', '!=', auth()->id())->get());
    }

    public static function withdraw(PaymentBatch $b): void
    {
        if (! in_array($b->status, ['menunggu', 'disetujui'], true) || $b->items()->where('status', '!=', 'siap')->exists()) {
            throw new BizException('Daftar ini sudah mulai dikirim.');
        }
        $b->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);
    }

    /** Persetujuan memerlukan kata sandi, dan bawaannya tidak boleh oleh pembuatnya sendiri. */
    public static function approve(PaymentBatch $b, string $password): void
    {
        Once::run($b, function () use ($b, $password) {
            $user = auth()->user();
            if ($b->status !== 'menunggu') {
                throw new BizException('Daftar ini tidak sedang menunggu persetujuan.');
            }
            if ($b->user_id === $user->id && ! Tenant::setting('bank.self_approve')) {
                throw new BizException('Pembuat daftar tidak boleh menyetujuinya sendiri. Bila perusahaan Anda hanya punya satu orang keuangan, izinkan di Pengaturan > Perusahaan > Akuntansi.');
            }
            if (! Hash::check($password, $user->password)) {
                throw new BizException('Kata sandi salah.');
            }
            $b->update(['status' => 'disetujui', 'approved_by' => $user->id, 'approved_at' => now()]);
        });
    }

    /** Kirim yang masih siap. Setiap tujuan ditandai lebih dulu, jadi tidak mungkin terkirim dua kali. */
    public static function send(PaymentBatch $b): string
    {
        $c = $b->bankConnection ?? throw new BizException('Daftar ini dibayar lewat berkas, bukan API.');
        if (! in_array($b->status, ['disetujui', 'dikirim', 'sebagian'], true)) {
            throw new BizException('Daftar ini belum disetujui.');
        }
        BankSnapService::token($c);
        $b->update(['status' => 'dikirim']);
        $until = microtime(true) + 20;
        foreach ($b->items()->where('status', 'siap')->orderBy('id')->get() as $i) {
            // Sisanya dilanjutkan oleh erp:sinkron supaya halaman tidak kehabisan waktu.
            if (microtime(true) > $until) {
                break;
            }
            if ($why = static::stale($i)) {
                $i->update(['status' => 'gagal', 'message' => $why, 'finished_at' => now()]);

                continue;
            }
            $claimed = PaymentBatchItem::whereKey($i->id)->where('status', 'siap')->update(['status' => 'dikirim', 'reference' => 'ERP'.$i->id.now()->format('ymdHis'), 'external_id' => BankSnapService::external(), 'method' => BankSnapService::route($c, $i), 'sent_at' => now()]);
            if ($claimed) {
                static::settle($i->refresh(), BankSnapService::transfer($c, $i));
            }
        }

        return static::finish($b);
    }

    /** Tagihan yang sudah dibayar lewat jalan lain tidak dikirim lagi. */
    protected static function stale(PaymentBatchItem $i): ?string
    {
        return match (true) {
            $i->kind === 'faktur' && (! $i->document || $i->document->status !== 'terbuka' || $i->document->total - $i->document->paid < $i->amount - 0.01) => 'Tagihannya sudah berubah atau lunas.',
            $i->kind === 'gaji' && $i->payslip?->payrollRun?->status !== 'posted' => 'Penggajiannya sudah dibayar atau dibatalkan.',
            $i->kind === 'klaim' && $i->expenseClaim?->status !== 'disetujui' => 'Klaimnya sudah dibayar atau dibatalkan.',
            default => null,
        };
    }

    protected static function settle(PaymentBatchItem $i, array $r): void
    {
        $i->update(['status' => $r['status'], 'message' => $r['pesan'], 'bank_reference' => $r['acuan'] ?? $i->bank_reference, 'finished_at' => $r['status'] === 'periksa' ? null : now()]);
        $r['status'] === 'berhasil' && static::post($i);
    }

    /** Tanyakan yang belum pasti ke bank. */
    public static function check(PaymentBatch $b): string
    {
        foreach ($b->items()->whereIn('status', ['periksa', 'dikirim'])->whereNotNull('sent_at')->get() as $i) {
            $b->bankConnection && static::settle($i, BankSnapService::status($b->bankConnection, $i));
        }

        return static::finish($b);
    }

    protected static function finish(PaymentBatch $b): string
    {
        $n = $b->items()->get()->countBy('status');
        $open = ($n['siap'] ?? 0) + ($n['dikirim'] ?? 0) + ($n['periksa'] ?? 0);
        $b->update(['status' => $open ? 'dikirim' : (($n['gagal'] ?? 0) ? 'sebagian' : 'selesai')]);

        return implode(', ', array_filter([($n['berhasil'] ?? 0).' berhasil', ($n['gagal'] ?? 0) ? $n['gagal'].' gagal' : null, $open ? $open.' menunggu' : null])).'.';
    }

    /** Yang gagal dicoba lagi memerlukan persetujuan baru. */
    public static function retry(PaymentBatch $b): PaymentBatch
    {
        $rows = $b->items()->where('status', 'gagal')->get();
        if ($rows->isEmpty()) {
            throw new BizException('Tidak ada yang gagal.');
        }

        return DB::transaction(function () use ($b, $rows) {
            $new = PaymentBatch::create(['date' => now(), 'account_id' => $b->account_id, 'bank_connection_id' => $b->bank_connection_id, 'user_id' => auth()->id(), 'notes' => 'Mengulang yang gagal dari '.$b->number]);
            foreach ($rows as $i) {
                $new->items()->create($i->only(['kind', 'document_id', 'payslip_id', 'expense_claim_id', 'partner_id', 'account_id', 'name', 'bank_code', 'bank_number', 'bank_holder', 'amount', 'remark']));
            }
            static::total($new);

            return $new;
        });
    }

    /** Dibayar sendiri lewat internet banking memakai berkas unduhan. */
    public static function markPaid(PaymentBatch $b, mixed $date): string
    {
        return Once::run($b, function () use ($b, $date) {
            if ($b->status !== 'disetujui' || $b->bank_connection_id) {
                throw new BizException('Hanya daftar yang disetujui dan dibayar lewat berkas yang bisa ditandai.');
            }
            Ledger::assertOpen($date);
            $b->update(['date' => $date]);
            foreach ($b->items()->where('status', 'siap')->get() as $i) {
                ($why = static::stale($i)) ? $i->update(['status' => 'gagal', 'message' => $why, 'finished_at' => now()]) : static::settle($i, ['status' => 'berhasil', 'pesan' => null]);
            }

            return static::finish($b);
        });
    }

    /** Catat ke buku. Bila gagal, uangnya tetap tercatat terkirim dan pencatatannya bisa diulang. */
    public static function post(PaymentBatchItem $i): bool
    {
        if ($i->is_posted || $i->status !== 'berhasil') {
            return false;
        }
        $b = $i->paymentBatch;
        $date = $b->bank_connection_id ? ($i->sent_at ?? now()) : $b->date;
        try {
            DB::transaction(function () use ($i, $b, $date) {
                // Pengiriman dari layar dan pemeriksaan otomatis bisa berjalan bersamaan; hanya satu yang boleh mencatat.
                if (! PaymentBatchItem::whereKey($i->id)->where('is_posted', false)->update(['is_posted' => true])) {
                    return;
                }
                $text = $b->number.' '.$i->name;
                match ($i->kind) {
                    'faktur' => $i->payment_id = PaymentService::post(PaymentService::create(['type' => 'bayar', 'partner_id' => $i->partner_id, 'account_id' => $b->account_id, 'method' => 'transfer', 'amount' => $i->amount, 'date' => $date, 'branch_id' => $i->document->branch_id, 'notes' => $text], [$i->document_id => $i->amount], false))->id,
                    'klaim' => HrService::payClaim($i->expenseClaim, $b->account_id, $date),
                    'gaji' => static::postSalary($i, $b, $date),
                    default => Ledger::post(['date' => $date, 'type' => 'kas', 'description' => trim($text.' '.$i->remark), 'partner_id' => $i->partner_id], [[$i->account_id, $i->amount, 0], [$b->account_id, 0, $i->amount]], $b),
                };
                $i->is_posted = true;
                $i->message = null;
                $i->save();
            });

            return true;
        } catch (BizException $e) {
            PaymentBatchItem::whereKey($i->id)->update(['is_posted' => false, 'payment_id' => null, 'message' => 'Uang sudah terkirim, tetapi belum tercatat di buku: '.$e->getMessage()]);
            $i->refresh();

            return false;
        }
    }

    protected static function postSalary(PaymentBatchItem $i, PaymentBatch $b, mixed $date): void
    {
        $run = $i->payslip->payrollRun;
        $j = Ledger::post(['date' => $date, 'type' => 'gaji', 'description' => 'Pembayaran '.$run->name.' '.$i->name], [['hutang_gaji', $i->amount, 0], [$b->account_id, 0, $i->amount]], $run);
        $paid = PaymentBatchItem::whereIn('payslip_id', $run->payslips()->pluck('id'))->where('is_posted', true)->where('id', '!=', $i->id)->sum('amount') + $i->amount;
        abs($paid - $run->net) < 0.01 && $run->update(['status' => 'dibayar', 'payment_journal_id' => $j?->id]);
    }

    public static function repost(PaymentBatch $b): string
    {
        $n = $b->items()->where('status', 'berhasil')->where('is_posted', false)->get()->filter(fn ($i) => static::post($i))->count();

        return $n.' pembayaran dicatat.';
    }

    public static function cancel(PaymentBatch $b): void
    {
        if (! in_array($b->status, ['draft', 'menunggu', 'disetujui'], true) || $b->items()->where('status', '!=', 'siap')->exists()) {
            throw new BizException('Yang sudah mulai dikirim tidak bisa dibatalkan.');
        }
        $b->update(['status' => 'batal']);
    }

    /** Berkas untuk unggah massal di internet banking bisnis. */
    public static function rows(PaymentBatch $b): array
    {
        return $b->items()->orderBy('id')->get()->map(fn ($i) => [$i->bank_code, BankSnapService::CODES[$i->bank_code] ?? '', $i->bank_number, $i->bank_holder, $i->amount, $i->remark, $i->name])->all();
    }

    /** Lanjutkan yang belum selesai; hanya untuk daftar yang sudah disetujui dan mulai dikirim oleh pengguna. */
    public static function resume(): int
    {
        $n = 0;
        foreach (PaymentBatch::where('status', 'dikirim')->whereNotNull('approved_at')->get() as $b) {
            static::check($b);
            $b->items()->where('status', 'siap')->exists() && static::send($b);
            $n++;
        }

        return $n;
    }
}
