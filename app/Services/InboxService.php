<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Jobs\SendOutbox;
use App\Jobs\SendReply;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Partner;
use App\Models\Ticket;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Satu kotak masuk untuk WhatsApp, obrolan situs, email, dan obrolan marketplace. */
class InboxService
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'situs' => 'Obrolan situs', 'email' => 'Email', 'tiktok' => 'Tokopedia & Shop', 'lazada' => 'Lazada'];

    public const FILES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    /**
     * Pesan dari luar. Nomor pesan yang sama hanya disimpan sekali.
     *
     * @param  array{id?: ?string, teks?: ?string, waktu?: mixed, berkas?: ?array{isi: string, nama: string, mime: string}, arah?: string}  $m
     */
    public static function receive(string $channel, string $external, array $person, array $m): ?ConversationMessage
    {
        return DB::transaction(function () use ($channel, $external, $person, $m) {
            $external = mb_substr($external, 0, 190);
            $c = Conversation::firstOrCreate(['channel' => $channel, 'external_id' => $external], ['name' => mb_substr($person['nama'] ?? '', 0, 150) ?: $external, 'handle' => $person['kontak'] ?? null, 'marketplace_shop_id' => $person['toko'] ?? null, 'meta' => $person['meta'] ?? null]);
            Conversation::whereKey($c->id)->lockForUpdate()->first();
            if (! empty($m['id']) && ConversationMessage::where('conversation_id', $c->id)->where('external_id', $m['id'])->exists()) {
                return null;
            }
            $in = ($m['arah'] ?? 'masuk') === 'masuk';
            $at = isset($m['waktu']) ? Carbon::parse($m['waktu'])->setTimezone(config('app.timezone')) : now();
            $file = null;
            if ($f = $m['berkas'] ?? null) {
                $ext = self::FILES[$f['mime']] ?? null;
                if ($ext && strlen($f['isi']) <= 10485760) {
                    $file = 'kotak-masuk/'.Tenant::id().'/'.Str::uuid().'.'.$ext;
                    Storage::disk('local')->put($file, $f['isi']);
                }
            }
            $text = mb_substr(trim((string) ($m['teks'] ?? '')), 0, 20000);
            $msg = ConversationMessage::create(['conversation_id' => $c->id, 'direction' => $in ? 'masuk' : 'keluar', 'body' => $text, 'file' => $file, 'file_name' => $f ? mb_substr($f['nama'], 0, 150) : null, 'mime' => $f['mime'] ?? null, 'external_id' => $m['id'] ?? null, 'status' => $in ? 'diterima' : 'terkirim', 'at' => $at]);
            $c->refresh();
            $new = ! $c->last_message_at || $at >= $c->last_message_at;
            $c->update(['partner_id' => $c->partner_id ?: static::partner($channel, $c->handle)?->id]
                + ($new ? ['last_text' => mb_substr($text ?: ($f['nama'] ?? 'Berkas'), 0, 180), 'last_message_at' => $at] : [])
                + ($in ? ['unread' => $c->unread + 1, 'status' => 'terbuka', 'last_in_at' => max($at, $c->last_in_at ?? $at)] : []));

            return $msg;
        });
    }

    protected static function partner(string $channel, ?string $handle): ?Partner
    {
        if (blank($handle)) {
            return null;
        }
        if (str_contains($handle, '@')) {
            return Partner::where('email', $handle)->first();
        }
        $phone = SendOutbox::phone($handle);

        // Nomor disimpan dengan penulisan yang berbeda-beda, jadi yang dibandingkan hanya angka belakangnya.
        return strlen($phone) < 9 ? null : Partner::where(fn ($q) => $q->where('whatsapp', 'like', '%'.substr($phone, -4))->orWhere('phone', 'like', '%'.substr($phone, -4)))->get()
            ->first(fn ($p) => in_array($phone, [SendOutbox::phone($p->whatsapp), SendOutbox::phone($p->phone)], true));
    }

    /** WhatsApp hanya mengizinkan balasan bebas dalam 24 jam sejak pesan terakhir pelanggan. */
    public static function closedWindow(Conversation $c): bool
    {
        return $c->channel === 'whatsapp' && Tenant::setting('whatsapp.driver') === 'cloud' && (! $c->last_in_at || $c->last_in_at < now()->subDay());
    }

    public static function reply(Conversation $c, string $text): ConversationMessage
    {
        $text = trim($text);
        if ($text === '') {
            throw new BizException('Tulis balasannya dulu.');
        }
        if (static::closedWindow($c)) {
            throw new BizException('Sudah lewat 24 jam sejak pesan terakhir pelanggan. WhatsApp hanya mengizinkan pesan template, kirim lewat Kampanye.');
        }
        $m = ConversationMessage::create(['conversation_id' => $c->id, 'direction' => 'keluar', 'body' => $text, 'status' => $c->channel === 'situs' ? 'terkirim' : 'antre', 'user_id' => auth()->id(), 'at' => now()]);
        $c->update(['unread' => 0, 'last_text' => mb_substr($text, 0, 180), 'last_message_at' => now(), 'user_id' => $c->user_id ?: auth()->id()]);
        $c->channel === 'situs' || SendReply::dispatch($m->id)->afterCommit();

        return $m;
    }

    /** Catatan untuk rekan kerja; tidak dikirim ke pelanggan. */
    public static function note(Conversation $c, string $text): void
    {
        trim($text) !== '' && ConversationMessage::create(['conversation_id' => $c->id, 'direction' => 'catatan', 'body' => trim($text), 'status' => 'catatan', 'user_id' => auth()->id(), 'at' => now()]);
    }

    /** Kirim ke saluran aslinya. Dipanggil dari antrean. @return ?string nomor pesan di saluran itu */
    public static function deliver(ConversationMessage $m): ?string
    {
        $c = $m->conversation;
        $http = Http::timeout(config('erp.http_timeout'));
        switch ($c->channel) {
            case 'whatsapp':
                $token = Tenant::setting('whatsapp.token');
                if (Tenant::setting('whatsapp.driver') === 'cloud') {
                    $to = ($c->meta['bsuid'] ?? false) ? ['recipient' => $c->external_id] : ['to' => $c->external_id];

                    return $http->withToken($token)->post('https://graph.facebook.com/v26.0/'.Tenant::setting('whatsapp.phone_id').'/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', ...$to, 'type' => 'text', 'text' => ['body' => $m->body]])->throw()->json('messages.0.id');
                }
                $r = $http->withHeaders(['Authorization' => $token])->asForm()->post('https://api.fonnte.com/send', ['target' => $c->external_id, 'message' => $m->body])->throw();
                if ($r->json('status') === false) {
                    throw new RuntimeException($r->json('reason') ?? 'Ditolak Fonnte');
                }

                return isset($r['id'][0]) ? (string) $r['id'][0] : null;
            case 'email':
                $company = Tenant::require();
                Mail::raw($m->body, function ($mail) use ($c, $company) {
                    $mail->to($c->external_id)->subject('Re: '.($c->meta['subjek'] ?? $company->name))->from(config('mail.from.address'), $company->name);
                    ($reply = Tenant::setting('inbox.imap.user') ?: $company->email) && str_contains($reply, '@') && $mail->replyTo($reply);
                    if ($id = $c->meta['pesan'] ?? null) {
                        $mail->getHeaders()->addTextHeader('In-Reply-To', "<$id>");
                        $mail->getHeaders()->addTextHeader('References', "<$id>");
                    }
                });

                return null;
            case 'tiktok': case 'lazada':
                return MarketplaceSync::say($c->marketplaceShop ?? throw new RuntimeException('Tokonya sudah dihapus.'), $c->external_id, $m->body);
        }
        throw new RuntimeException('Saluran ini belum bisa membalas.');
    }

    public static function toTicket(Conversation $c): Ticket
    {
        $last = $c->messages()->where('direction', 'masuk')->latest('id')->limit(5)->pluck('body')->reverse()->implode("\n");

        return ProjectService::createTicket(['subject' => mb_substr($c->meta['subjek'] ?? 'Pesan dari '.$c->name, 0, 200), 'description' => $last, 'channel' => $c->channel, 'partner_id' => $c->partner_id, 'contact_name' => $c->name]);
    }

    /** Isi pesan WhatsApp Cloud API. */
    public static function fromWhatsapp(array $payload): int
    {
        $n = 0;
        foreach ($payload['entry'] ?? [] as $e) {
            foreach ($e['changes'] ?? [] as $ch) {
                $v = $ch['value'] ?? [];
                if (isset($v['metadata']['phone_number_id']) && (string) $v['metadata']['phone_number_id'] !== (string) Tenant::setting('whatsapp.phone_id')) {
                    continue;
                }
                $names = collect($v['contacts'] ?? [])->keyBy(fn ($c) => (string) ($c['wa_id'] ?? $c['user_id'] ?? ''));
                foreach ($v['messages'] ?? [] as $m) {
                    // Pelanggan yang menyembunyikan nomornya hanya membawa user_id.
                    $id = (string) ($m['from'] ?? $m['from_user_id'] ?? '');
                    if ($id === '') {
                        continue;
                    }
                    $hidden = empty($m['from']);
                    $type = $m['type'] ?? 'text';
                    $text = match ($type) {
                        'text' => $m['text']['body'] ?? '', 'button' => $m['button']['text'] ?? '', 'interactive' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '',
                        'image', 'document', 'video' => $m[$type]['caption'] ?? '', 'location' => 'Lokasi: https://www.google.com/maps?q='.($m['location']['latitude'] ?? '').','.($m['location']['longitude'] ?? ''), default => '['.$type.']',
                    };
                    $file = in_array($type, ['image', 'document'], true) ? static::media($m[$type]) : null;
                    static::receive('whatsapp', $id, ['nama' => $names[$id]['profile']['name'] ?? ($hidden ? 'Pelanggan WhatsApp' : '+'.$id), 'kontak' => $hidden ? null : $id, 'meta' => ['bsuid' => $hidden]], ['id' => $m['id'] ?? null, 'teks' => $text, 'waktu' => isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : null, 'berkas' => $file]) && $n++;
                }
                foreach ($v['statuses'] ?? [] as $s) {
                    $row = ConversationMessage::where('external_id', $s['id'] ?? '-')->where('direction', 'keluar')->first();
                    $row?->update(['status' => ['sent' => 'terkirim', 'delivered' => 'sampai', 'read' => 'dibaca', 'failed' => 'gagal'][$s['status'] ?? ''] ?? $row->status, 'error' => $s['errors'][0]['title'] ?? null]);
                }
            }
        }

        return $n;
    }

    protected static function media(array $m): ?array
    {
        if (! isset(self::FILES[$m['mime_type'] ?? '']) || ! preg_match('/^\d+$/', (string) ($m['id'] ?? ''))) {
            return null;
        }

        return rescue(function () use ($m) {
            $http = Http::withToken(Tenant::setting('whatsapp.token'))->timeout(config('erp.http_timeout'));
            $url = (string) $http->get('https://graph.facebook.com/v26.0/'.$m['id'])->throw()->json('url');
            // Berkas hanya diambil dari alamat milik Meta, karena tokennya ikut terkirim.
            if (! preg_match('#^https://([a-z0-9.-]+\.)?(fbsbx\.com|facebook\.com|whatsapp\.net)/#', $url)) {
                return null;
            }

            return ['isi' => $http->get($url)->throw()->body(), 'nama' => $m['filename'] ?? 'gambar.'.self::FILES[$m['mime_type']], 'mime' => $m['mime_type']];
        }, null, false);
    }

    public static function fromFonnte(array $d): bool
    {
        $id = preg_replace('/[^0-9a-z@.\-]/i', '', (string) ($d['sender'] ?? ''));
        if ($id === '' || ! empty($d['member'])) {
            return false;
        }

        return (bool) static::receive('whatsapp', $id, ['nama' => $d['name'] ?? null, 'kontak' => $id], ['id' => isset($d['inboxid']) ? 'f'.$d['inboxid'] : null, 'teks' => trim(($d['message'] ?? '').(! empty($d['url']) ? "\n[".($d['filename'] ?? 'berkas').']' : ''))]);
    }

    /** Kunci acak di alamat webhook Fonnte dan sandi verifikasi Meta, dibuat sekali. */
    public static function hook(): string
    {
        $key = Tenant::setting('inbox.hook');
        if (! $key) {
            $company = Tenant::require();
            $company->saveSettings(['inbox.hook' => $key = bin2hex(random_bytes(20))]);
            Tenant::set($company->refresh());
        }

        return $key;
    }
}
