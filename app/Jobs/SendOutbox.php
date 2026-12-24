<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\OutboxMessage;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** Kirim satu email atau WhatsApp dari kotak keluar. */
class SendOutbox implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $m = OutboxMessage::withoutGlobalScopes()->find($this->messageId);
        if (! $m || $m->status === 'terkirim') {
            return;
        }
        $company = Company::find($m->company_id);
        Tenant::run($company, function () use ($m, $company) {
            try {
                if ($m->channel === 'email') {
                    Mail::raw($m->body, function ($mail) use ($m, $company) {
                        $mail->to($m->recipient)->subject($m->subject ?: $company->name)->from(config('mail.from.address'), $company->name);
                        $company->email && $mail->replyTo($company->email);
                    });
                } else {
                    static::whatsapp($m);
                }
                $m->update(['status' => 'terkirim', 'sent_at' => now(), 'error' => null]);
            } catch (\Throwable $e) {
                $m->update(['status' => 'gagal', 'error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        });
    }

    protected static function whatsapp(OutboxMessage $m): void
    {
        $phone = static::phone($m->recipient);
        $token = Tenant::setting('whatsapp.token');
        $http = Http::timeout(config('erp.http_timeout'));
        match (Tenant::setting('whatsapp.driver')) {
            'fonnte' => (function () use ($http, $token, $phone, $m) {
                $r = $http->withHeaders(['Authorization' => $token])->asForm()->post('https://api.fonnte.com/send', ['target' => $phone, 'message' => $m->body])->throw();
                if ($r->json('status') === false) {
                    throw new \RuntimeException($r->json('reason') ?? 'Ditolak Fonnte');
                }
            })(),
            'cloud' => $http->withToken($token)->post('https://graph.facebook.com/v21.0/'.Tenant::setting('whatsapp.phone_id').'/messages', [
                'messaging_product' => 'whatsapp', 'to' => $phone, ...static::content($m->body),
            ])->throw(),
            default => throw new \RuntimeException('WhatsApp belum diatur. Isi di Pengaturan > Perusahaan > Integrasi, atau kirim manual lewat tombol WhatsApp.'),
        };
    }

    /** Meta hanya mengizinkan pesan bebas dalam 24 jam setelah pelanggan menghubungi. Di luar itu harus lewat template. */
    protected static function content(string $body): array
    {
        $template = Tenant::setting('whatsapp.template');
        if (! $template) {
            return ['type' => 'text', 'text' => ['body' => $body]];
        }
        // Variabel template tidak boleh berisi baris baru, tab, atau lebih dari empat spasi beruntun.
        $line = mb_substr(trim(preg_replace(['/\s*\R+\s*/u', '/\s{2,}/u'], [' | ', ' '], $body)), 0, 1000);

        return ['type' => 'template', 'template' => ['name' => $template, 'language' => ['code' => Tenant::setting('whatsapp.language') ?: 'id'], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $line]]]]]];
    }

    public static function phone(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }
}
