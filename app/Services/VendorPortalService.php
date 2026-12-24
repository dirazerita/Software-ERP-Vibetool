<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Partner;
use App\Models\User;
use App\Models\VendorCode;
use App\Models\VendorInvoice;
use App\Support\Once;
use App\Support\Perm;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Portal pemasok: masuk dengan kode email, konfirmasi pesanan, dan kirim faktur. */
class VendorPortalService
{
    protected static function find(string $email): ?Partner
    {
        return Partner::where('is_vendor', true)->where('is_blocked', false)->where(fn ($q) => $q->whereNull('vendor_status')->orWhere('vendor_status', 'disetujui'))->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->orderBy('id')->first();
    }

    /** Kode dikirim langsung, tidak lewat kotak keluar, supaya tidak terbaca staf. */
    public static function sendCode(string $email): void
    {
        $partner = static::find($email);
        if (! $partner || VendorCode::where('partner_id', $partner->id)->where('created_at', '>', now()->subMinute())->exists()) {
            return;
        }
        $code = (string) random_int(100000, 999999);
        VendorCode::where('partner_id', $partner->id)->delete();
        VendorCode::create(['partner_id' => $partner->id, 'code' => hash_hmac('sha256', $code, config('app.key')), 'expires_at' => now()->addMinutes(15)]);
        $c = Tenant::require();
        Mail::raw("Kode masuk portal pemasok {$c->name}: $code\n\nBerlaku 15 menit. Abaikan email ini bila Anda tidak memintanya.", fn ($m) => $m->to($partner->email)->subject("Kode masuk $code")->from(config('mail.from.address'), $c->name));
    }

    public static function login(string $email, string $code): Partner
    {
        $partner = static::find($email);
        $row = $partner ? VendorCode::where('partner_id', $partner->id)->where('expires_at', '>', now())->latest('id')->first() : null;
        if (! $row || $row->tries >= 5 || ! hash_equals($row->code, hash_hmac('sha256', trim($code), config('app.key')))) {
            $row?->increment('tries');

            throw new BizException('Kode salah atau sudah tidak berlaku. Minta kode baru.');
        }
        $row->delete();

        return $partner;
    }

    public static function register(array $data): Partner
    {
        if (Partner::whereRaw('LOWER(email) = ?', [mb_strtolower($data['email'])])->where('is_vendor', true)->exists()) {
            throw new BizException('Email ini sudah terdaftar. Silakan masuk atau hubungi kami.');
        }
        $p = Partner::create(['is_vendor' => true, 'is_customer' => false, 'vendor_status' => 'menunggu', 'group' => 'Pendaftar portal'] + $data);
        static::tell('Pemasok baru mendaftar', $p->name);

        return $p;
    }

    public static function decide(Partner $partner, bool $yes): void
    {
        if ($partner->vendor_status !== 'menunggu') {
            throw new BizException('Pendaftaran ini sudah diputuskan.');
        }
        $partner->update(['vendor_status' => $yes ? 'disetujui' : 'ditolak']);
        $c = Tenant::require();
        AutomationService::queue('email', $partner->email, 'Pendaftaran pemasok '.$c->name, $yes ? "Yth. {$partner->name},\n\nPendaftaran Anda disetujui. Masuk ke portal pemasok di:\n".route('pemasok', $c->slug) : "Yth. {$partner->name},\n\nMohon maaf, pendaftaran Anda belum bisa kami terima.", $partner);
    }

    public static function confirmOrder(Document $po, string $promised, ?string $note): void
    {
        Once::run($po, function () use ($po, $promised, $note) {
            if ($po->type !== 'pesanan_beli' || $po->status !== 'terbuka') {
                throw new BizException('Pesanan ini sudah ditutup.');
            }
            $po->update(['meta' => array_merge($po->meta ?? [], ['pemasok' => ['pada' => now()->toDateTimeString(), 'janji' => $promised]])]);
            $po->comments()->create(['author_name' => $po->partner->name, 'is_public' => true, 'body' => 'Pesanan dikonfirmasi, dikirim '.date('d/m/Y', strtotime($promised)).($note ? '. '.$note : '')]);
        });
        static::tell('Pesanan dikonfirmasi pemasok', $po->number.' - '.$po->partner->name, $po->user_id);
    }

    public static function submitInvoice(Partner $partner, Document $po, array $data, string $file): VendorInvoice
    {
        if ((int) $po->partner_id !== (int) $partner->id || $po->type !== 'pesanan_beli' || ! in_array($po->status, ['terbuka', 'selesai'], true)) {
            throw new BizException('Pesanan itu tidak bisa ditagih.');
        }
        if (VendorInvoice::where('partner_id', $partner->id)->where('number', $data['number'])->exists()) {
            throw new BizException('Nomor faktur itu sudah pernah dikirim.');
        }
        $v = VendorInvoice::create($data + ['partner_id' => $partner->id, 'order_id' => $po->id, 'file' => $file]);
        static::tell('Faktur baru dari pemasok', $partner->name.' '.$v->number.', '.Rp::f($v->amount));

        return $v;
    }

    /** Jadikan draf faktur pembelian dari pesanannya. Harga dan jumlah tetap mengikuti PO dan penerimaan. */
    public static function accept(VendorInvoice $v): Document
    {
        return Once::run($v, function () use ($v) {
            if ($v->status !== 'menunggu') {
                throw new BizException('Faktur ini sudah diproses.');
            }

            return DB::transaction(function () use ($v) {
                $bill = DocumentService::convert($v->order, 'faktur_beli', ['reference' => $v->number, 'tax_number' => $v->tax_number, 'date' => $v->date->format('Y-m-d')]);
                $gap = round($v->amount - $bill->total, 2);
                abs($gap) >= 1 && $bill->comments()->create(['user_id' => auth()->id(), 'body' => 'Faktur pemasok '.Rp::f($v->amount).', sedangkan hitungan PO/penerimaan '.Rp::f($bill->total).'. Selisih '.Rp::f($gap).'. Periksa sebelum diposting.']);
                $v->update(['status' => 'diterima', 'document_id' => $bill->id]);

                return $bill;
            });
        });
    }

    public static function reject(VendorInvoice $v, string $reason): void
    {
        if ($v->status !== 'menunggu') {
            throw new BizException('Faktur ini sudah diproses.');
        }
        $v->update(['status' => 'ditolak', 'reason' => $reason]);
        $v->partner?->email && AutomationService::queue('email', $v->partner->email, 'Faktur '.$v->number.' perlu diperbaiki', "Yth. {$v->partner->name},\n\nFaktur {$v->number} belum bisa kami proses: $reason", $v);
    }

    /** Beri tahu pembuat pesanan, atau semua yang memegang pembelian. */
    protected static function tell(string $title, string $body, ?int $userId = null): void
    {
        $users = User::where('is_active', true)->whereHas('companies', fn ($q) => $q->where('companies.id', Tenant::id()))->when($userId, fn ($q) => $q->whereKey($userId))->get()->filter(fn ($u) => Perm::can('pembelian', 'proses', $u));
        $users->isNotEmpty() && Notification::make()->title($title)->body($body)->info()->sendToDatabase($users);
    }
}
