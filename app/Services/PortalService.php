<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Contract;
use App\Models\Document;
use App\Models\Partner;
use App\Models\SignRequest;
use App\Models\Ticket;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

/** Halaman untuk orang luar: portal pelanggan, tiket, dan tanda tangan. */
class PortalService
{
    public static function link(Partner $partner): string
    {
        if (! $partner->portal_token) {
            $partner->update(['portal_token' => bin2hex(random_bytes(20))]);
        }

        return route('portal', $partner->portal_token);
    }

    public static function notifyLink(Partner $partner): void
    {
        Notification::make()->title('Tautan portal '.$partner->name)->body(static::link($partner))->success()->persistent()->send();
    }

    public static function replyTicket(Ticket $ticket, string $text): void
    {
        $ticket->comments()->create(['user_id' => auth()->id(), 'body' => $text, 'is_public' => true]);
        $ticket->update(['status' => 'menunggu', 'first_response_at' => $ticket->first_response_at ?? now()]);
        $to = $ticket->contact_email ?: $ticket->partner?->email;
        $to && AutomationService::queue('email', $to, 'Balasan tiket '.$ticket->number, $text."\n\nLihat dan balas di: ".route('tiket.lihat', $ticket->token), $ticket);
    }

    /** Sidik isi dokumen, supaya perubahan setelah ditandatangani ketahuan. */
    public static function hash(Model $model): string
    {
        $data = $model instanceof Contract
            ? $model->only(['number', 'title', 'partner_id', 'value', 'terms', 'file']) + ['mulai' => $model->starts_at?->format('Y-m-d'), 'akhir' => $model->ends_at?->format('Y-m-d')]
            : ($model instanceof Document ? $model->only(['number', 'partner_id', 'total', 'notes', 'terms']) + ['baris' => $model->lines()->get(['description', 'qty', 'price', 'discount'])->toArray()] : $model->getAttributes());

        return hash('sha256', json_encode($data));
    }

    public static function requestSignature(Model $model, array $data): SignRequest
    {
        $req = SignRequest::create(['signable_type' => $model::class, 'signable_id' => $model->getKey(), 'title' => $model->label(), 'token' => bin2hex(random_bytes(20)), 'signer_name' => $data['nama'], 'signer_email' => $data['email'] ?? null, 'content_hash' => static::hash($model)]);
        ! empty($data['email']) && AutomationService::queue('email', $data['email'], 'Permintaan tanda tangan: '.$req->title, "Yth. {$data['nama']},\n\nMohon periksa dan tanda tangani dokumen di tautan berikut:\n".route('ttd', $req->token), $model);

        return $req;
    }

    public static function sign(SignRequest $req, string $image, string $name, ?string $ip): void
    {
        if ($req->status !== 'menunggu') {
            throw new BizException('Permintaan ini sudah tidak berlaku.');
        }
        if ($req->content_hash !== static::hash($req->signable)) {
            throw new BizException('Isi dokumen berubah sejak permintaan dibuat. Minta tautan baru.');
        }
        if (! preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $image) || strlen($image) > 400000 || strlen($image) < 300) {
            throw new BizException('Tanda tangan belum terbaca. Coba gambar ulang.');
        }
        $req->update(['status' => 'ditandatangani', 'signature' => $image, 'signer_name' => $name, 'signed_at' => now(), 'ip' => $ip]);
        $req->signable instanceof Contract && $req->signable->status === 'draft' && $req->signable->update(['status' => 'aktif']);
    }
}
