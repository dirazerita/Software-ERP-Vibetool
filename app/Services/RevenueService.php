<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\JournalLine;
use App\Models\RevenueContract;
use App\Models\RevenueObligation;
use App\Models\RevenueRecognition;
use App\Support\Once;
use App\Support\Rp;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pendapatan dari kontrak dengan pelanggan (PSAK 115, sebelumnya PSAK 72): harga kontrak dibagi ke tiap janji menurut
 * harga jual sendirinya, lalu diakui saat janji dipenuhi, lepas dari kapan tagihannya terbit.
 */
class RevenueService
{
    public const METHODS = ['sekaligus' => 'Saat diserahkan', 'garis_lurus' => 'Merata selama masa kontrak', 'progres' => 'Menurut kemajuan pekerjaan'];

    public static function total(RevenueContract $c): float
    {
        return round($c->price + $c->variable_price, 2);
    }

    /** Bagi harga kontrak ke tiap janji sebanding harga jual sendirinya. */
    public static function allocate(RevenueContract $c): void
    {
        $rows = $c->obligations()->orderBy('id')->get();
        $sum = $rows->sum('standalone_price');
        if ($rows->isEmpty() || $sum <= 0) {
            throw new BizException('Isi paling sedikit satu janji beserta harga jual sendirinya.');
        }
        $left = static::total($c);
        foreach ($rows as $i => $o) {
            $v = $i === $rows->count() - 1 ? round($left, 2) : round(static::total($c) * $o->standalone_price / $sum, 2);
            $o->update(['allocated' => $v]);
            $left -= $v;
        }
    }

    public static function activate(RevenueContract $c): void
    {
        Once::run($c, function () use ($c) {
            if ($c->status !== 'draft') {
                throw new BizException('Kontrak ini sudah aktif.');
            }
            if (static::total($c) <= 0) {
                throw new BizException('Harga kontrak harus lebih dari nol.');
            }
            foreach ($c->obligations as $o) {
                if ($o->method === 'garis_lurus' && (! $o->starts_at || ! $o->ends_at || $o->ends_at < $o->starts_at)) {
                    throw new BizException("Isi tanggal mulai dan selesai untuk {$o->name}.");
                }
            }
            static::allocate($c);
            $c->update(['status' => 'aktif']);
        });
    }

    /** Porsi yang sudah dipenuhi sampai tanggal tertentu. */
    protected static function portion(RevenueObligation $o, Carbon $at): float
    {
        return match ($o->method) {
            'garis_lurus' => $at < $o->starts_at ? 0 : min(1, ($o->starts_at->diffInDays($at->copy()->startOfDay()) + 1) / ($o->starts_at->diffInDays($o->ends_at) + 1)),
            'progres' => min(1, $o->progress / 100),
            default => $o->satisfied_at && $o->satisfied_at <= $at ? 1 : 0,
        };
    }

    /** Akui yang sudah menjadi hak sampai tanggal ini. Bagi pendapatan merata, per akhir bulan. */
    public static function recognize(RevenueContract $c, mixed $date, ?string $why = null): float
    {
        return Once::run($c, function () use ($c, $date, $why) {
            if ($c->status !== 'aktif') {
                return 0.0;
            }
            $at = Carbon::parse($date)->endOfDay();
            $lines = [];
            $made = [];
            $sum = 0.0;
            foreach ($c->obligations()->get() as $o) {
                $gain = round($o->allocated * static::portion($o, $at) - $o->recognized, 2);
                if (abs($gain) < 0.01) {
                    continue;
                }
                $lines[] = [$o->account_id ?: 'pendapatan_jasa', 0, $gain, ['description' => $c->number.' '.$o->name]];
                $o->update(['recognized' => round($o->recognized + $gain, 2)]);
                $made[] = $o->recognitions()->create(['period' => $at->format('Y-m'), 'date' => $at->format('Y-m-d'), 'amount' => $gain, 'reason' => $why]);
                $sum += $gain;
            }
            if (! $lines) {
                return 0.0;
            }
            $j = Ledger::post(['date' => $at, 'type' => 'pendapatan', 'partner_id' => $c->partner_id, 'description' => 'Pengakuan pendapatan '.$c->number], [...static::move($c, 0, $sum), ...$lines], $c);
            foreach ($made as $m) {
                $m->update(['journal_id' => $j?->id]);
            }

            return round($sum, 2);
        });
    }

    /** Baris jurnal untuk menaruh kontrak di sisi yang benar: aset bila lebih dulu bekerja, liabilitas bila lebih dulu ditagih. */
    protected static function move(RevenueContract $c, float $billed, float $recognized): array
    {
        $b = round($c->billed + $billed, 2);
        $r = round($c->recognized + $recognized, 2);
        $asset = max(0, round($r - $b, 2));
        $liability = max(0, round($b - $r, 2));
        $lines = [['aset_kontrak', $asset - $c->asset, 0], ['liabilitas_kontrak', 0, $liability - $c->liability]];
        $c->update(['billed' => $b, 'recognized' => $r, 'asset' => $asset, 'liability' => $liability, 'status' => abs($b - $r) < 0.01 && abs($c->obligations()->sum('allocated') - $r) < 0.01 ? 'selesai' : 'aktif']);

        return $lines;
    }

    /** Kontrak untuk sebuah faktur: ditunjuk langsung atau lewat pesanannya. */
    public static function forInvoice(Document $doc): ?RevenueContract
    {
        if ($doc->is_dp) {
            return null;
        }
        if ($doc->revenue_contract_id) {
            return RevenueContract::where('status', 'aktif')->find($doc->revenue_contract_id);
        }
        $orders = collect([$doc->source_id, $doc->source?->source_id])->filter();

        return $orders->isEmpty() ? null : RevenueContract::where('status', 'aktif')->whereIn('document_id', $orders)->first();
    }

    /** Pengganti baris pendapatan di jurnal faktur. */
    public static function invoice(RevenueContract $c, Document $doc, float $amount): array
    {
        $c = RevenueContract::lockForUpdate()->findOrFail($c->id);
        $doc->revenue_contract_id = $c->id;

        return static::move($c, $amount, 0);
    }

    /** Faktur batal: jurnalnya sudah dibalik, tinggal menata ulang aset dan liabilitas kontrak. */
    public static function uninvoice(Document $doc): void
    {
        $c = $doc->revenue_contract_id ? RevenueContract::lockForUpdate()->find($doc->revenue_contract_id) : null;
        if (! $c) {
            return;
        }
        $rate = $doc->rate ?: 1;
        $amount = round($doc->lines->sum('total') * $rate, 2);
        // Saldo sesudah pembalikan dibaca dari jurnal kontrak ini.
        $now = fn (string $role) => (float) JournalLine::where('account_id', Ledger::account($role)->id)->whereHas('journal', fn ($q) => $q->where(fn ($q) => $q->where('source_type', RevenueContract::class)->where('source_id', $c->id))
            ->orWhere(fn ($q) => $q->where('source_type', Document::class)->whereIn('source_id', Document::where('revenue_contract_id', $c->id)->select('id'))))->selectRaw('COALESCE(SUM(debit - credit),0) v')->value('v');
        $c->forceFill(['asset' => round($now('aset_kontrak'), 2), 'liability' => round(-$now('liabilitas_kontrak'), 2)])->save();
        Ledger::post(['date' => now(), 'type' => 'pendapatan', 'partner_id' => $c->partner_id, 'description' => 'Penataan ulang kontrak '.$c->number], static::move($c, -$amount, 0), $c);
    }

    public static function satisfy(RevenueContract $c, int $obligationId, mixed $date): float
    {
        $o = $c->obligations()->findOrFail($obligationId);
        if ($o->method !== 'sekaligus' || $o->satisfied_at) {
            throw new BizException('Janji ini sudah dipenuhi atau diakui dengan cara lain.');
        }
        $o->update(['satisfied_at' => $date]);

        return static::recognize($c, $date, 'Diserahkan');
    }

    public static function progress(RevenueContract $c, int $obligationId, float $pct, mixed $date): float
    {
        $o = $c->obligations()->findOrFail($obligationId);
        if ($o->method !== 'progres') {
            throw new BizException('Janji ini tidak memakai kemajuan pekerjaan.');
        }
        if ($pct < 0 || $pct > 100) {
            throw new BizException('Kemajuan antara 0 dan 100 persen.');
        }
        $o->update(['progress' => $pct]);

        return static::recognize($c, $date, 'Kemajuan '.Rp::n($pct, 1).'%');
    }

    /** Harga kontrak berubah: selisih untuk bagian yang sudah dikerjakan langsung diakui. */
    public static function modify(RevenueContract $c, float $price, float $variable, mixed $date): float
    {
        if ($c->status !== 'aktif') {
            throw new BizException('Hanya kontrak aktif yang bisa diubah harganya.');
        }
        if ($price + $variable <= 0) {
            throw new BizException('Harga kontrak harus lebih dari nol.');
        }

        return DB::transaction(function () use ($c, $price, $variable, $date) {
            $c->update(['price' => $price, 'variable_price' => $variable]);
            static::allocate($c);

            return static::recognize($c, $date, 'Perubahan harga kontrak');
        });
    }

    /** Akhir bulan yang sudah lewat, untuk semua kontrak aktif. */
    public static function due(?Carbon $today = null): int
    {
        $today ??= now();
        $n = 0;
        foreach (RevenueContract::where('status', 'aktif')->whereHas('obligations', fn ($q) => $q->where('method', 'garis_lurus'))->get() as $c) {
            $from = $c->obligations()->where('method', 'garis_lurus')->min('starts_at');
            $last = RevenueRecognition::whereIn('revenue_obligation_id', $c->obligations()->where('method', 'garis_lurus')->pluck('id'))->max('date');
            $month = Carbon::parse($last ? Carbon::parse($last)->addDay() : $from)->startOfMonth();
            for (; $month->copy()->endOfMonth() < $today->copy()->startOfDay(); $month->addMonth()) {
                static::recognize($c, $month->copy()->endOfMonth()) != 0 && $n++;
            }
        }

        return $n;
    }

    /** Rencana pengakuan per bulan ke depan. */
    public static function plan(RevenueContract $c): array
    {
        $out = [];
        foreach ($c->obligations as $o) {
            if ($o->method !== 'garis_lurus' || ! $o->starts_at || ! $o->ends_at) {
                continue;
            }
            $before = 0.0;
            for ($m = $o->starts_at->copy()->startOfMonth(); $m <= $o->ends_at; $m->addMonth()) {
                $sum = round($o->allocated * static::portion($o, $m->copy()->endOfMonth()), 2);
                $out[$m->format('Y-m')] = round(($out[$m->format('Y-m')] ?? 0) + $sum - $before, 2);
                $before = $sum;
            }
        }
        ksort($out);

        return $out;
    }
}
