<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Support\Tenant;
use Carbon\Carbon;
use finfo;
use Throwable;
use Webklex\PHPIMAP\ClientManager;

/** Email masuk dari kotak surat perusahaan (IMAP) ke kotak masuk bersama. */
class MailboxService
{
    public static function ready(): bool
    {
        return filled(Tenant::setting('inbox.imap.host')) && filled(Tenant::setting('inbox.imap.user')) && filled(Tenant::setting('inbox.imap.password'));
    }

    /** Surat yang belum dibaca. Surat ditandai sudah dibaca setelah tersimpan di sini. */
    public static function pull(int $max = 30): int
    {
        if (! static::ready()) {
            return 0;
        }
        $port = (int) Tenant::setting('inbox.imap.port', 993);
        try {
            $client = (new ClientManager)->make([
                'host' => Tenant::setting('inbox.imap.host'), 'port' => $port, 'encryption' => Tenant::setting('inbox.imap.security', $port === 993 ? 'ssl' : 'starttls') ?: false, 'validate_cert' => true,
                'username' => Tenant::setting('inbox.imap.user'), 'password' => Tenant::setting('inbox.imap.password'), 'protocol' => 'imap', 'timeout' => 20,
            ]);
            $client->connect();
        } catch (Throwable $e) {
            report($e);
            throw new BizException('Kotak email tidak bisa dibuka. Periksa server, nama pengguna, dan kata sandinya.');
        }
        $n = 0;
        try {
            $folder = $client->getFolder(Tenant::setting('inbox.imap.folder', 'INBOX') ?: 'INBOX');
            foreach ($folder->query()->unseen()->since(now()->subDays(14))->leaveUnread()->limit($max)->get() as $mail) {
                static::store($mail) && $n++;
                $mail->setFlag('Seen');
            }
        } finally {
            $client->disconnect();
        }

        return $n;
    }

    protected static function store(object $mail): bool
    {
        $from = $mail->getFrom()->first();
        $address = strtolower(trim((string) ($from->mail ?? '')));
        // Surat dari alamat sendiri dan balasan otomatis tidak dijadikan percakapan.
        if (! filter_var($address, FILTER_VALIDATE_EMAIL) || $address === strtolower((string) Tenant::setting('inbox.imap.user')) || preg_match('/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply)@/', $address)) {
            return false;
        }
        $id = trim((string) $mail->getMessageId(), '<> ');
        $subject = trim((string) $mail->getSubject());
        $text = $mail->hasTextBody() ? $mail->getTextBody() : strip_tags(preg_replace(['/<(style|script)\b.*?<\/\1>/is', '/<br\s*\/?>|<\/(p|div|tr|li)>/i'], ['', "\n"], (string) $mail->getHTMLBody()));
        $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $person = ['nama' => trim((string) ($from->personal ?? '')) ?: $address, 'kontak' => $address];
        $at = rescue(fn () => Carbon::parse((string) $mail->getDate()), now(), false);
        $first = InboxService::receive('email', $address, $person, ['id' => $id ?: null, 'teks' => ($subject !== '' ? $subject."\n\n" : '').trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $text))), 'waktu' => $at]);
        if (! $first) {
            return false;
        }
        $first->conversation->update(['meta' => ['subjek' => preg_replace('/^(re|fwd?|bls|trs):\s*/i', '', $subject), 'pesan' => $id]]);
        $files = [];
        foreach ($mail->getAttachments() as $i => $a) {
            $body = (string) $a->getContent();
            $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: '';
            if ($i < 10 && isset(InboxService::FILES[$mime])) {
                $m = InboxService::receive('email', $address, $person, ['id' => $id.'#'.$i, 'teks' => '', 'waktu' => $at, 'berkas' => ['isi' => $body, 'nama' => (string) ($a->getName() ?: 'lampiran'), 'mime' => $mime]]);
                $m?->file && $files[] = ['path' => $m->file, 'nama' => $m->file_name, 'mime' => $mime];
            }
        }
        AgentService::fromMail($first->conversation->refresh(), $subject, $text, $files);

        return true;
    }
}
