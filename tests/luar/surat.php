<?php

/* Mengirim surat ke GreenMail, menariknya lewat IMAP dengan erp:sinkron, memeriksa isinya, lalu membalas. */

use App\Models\Company;
use App\Models\Conversation;
use App\Services\InboxService;
use App\Support\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$pasti = function (bool $ok, string $apa) {
    if (! $ok) {
        fwrite(STDERR, "GAGAL: $apa\n");
        exit(1);
    }
};
$smtp = new Mailer(Transport::fromDsn('smtp://127.0.0.1:3025?auto_tls=false'));
$gambar = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$smtp->send((new Email)->from(new Address('budi@contoh.test', 'Budi Santoso'))->to('cs@example.test')->subject('Tanya stok kopi')->text("Halo,\napakah kopi Gayo masih ada? Terima kasih.")->attach($gambar, 'foto.png', 'image/png')->attach('MZ', 'program.exe', 'application/octet-stream'));
$smtp->send((new Email)->from('sari@contoh.test')->to('cs@example.test')->subject('=?UTF-8?Q?x?= Surat HTML')->html('<style>p{color:red}</style><p>Harga &amp; ongkir?</p><script>alert(1)</script>'));

$company = Company::where('slug', 'kopi-nusantara-jaya')->firstOrFail();
$company->saveSettings(['inbox.imap.host' => '127.0.0.1', 'inbox.imap.port' => 3143, 'inbox.imap.security' => 'notls', 'inbox.imap.user' => 'cs@example.test', 'inbox.imap.password' => 'rahasia']);
foreach ([1, 2] as $_) {
    $pasti(Artisan::call('erp:sinkron', ['--perusahaan' => $company->slug]) === 0, 'erp:sinkron');
    echo Artisan::output();
}
Tenant::run($company->refresh(), function () use ($pasti) {
    $c = Conversation::where('channel', 'email')->where('external_id', 'budi@contoh.test')->firstOrFail();
    $pasti($c->name === 'Budi Santoso' && $c->messages()->count() === 2, 'satu surat dan satu lampiran, tidak ganda: '.$c->messages()->count());
    $pasti(str_contains($c->messages()->oldest('id')->first()->body, 'kopi Gayo'), 'isi surat terbaca');
    $pasti($c->messages()->whereNotNull('file')->sole()->mime === 'image/png', 'lampiran gambar tersimpan, program tidak');
    $html = Conversation::where('channel', 'email')->where('external_id', 'sari@contoh.test')->firstOrFail()->messages()->sole()->body;
    $pasti(str_contains($html, 'Harga & ongkir?') && ! str_contains($html, 'alert') && ! str_contains($html, 'color'), 'surat HTML dibersihkan: '.$html);
    $m = InboxService::reply($c, 'Masih ada, Pak.');
    $pasti($m->refresh()->status === 'terkirim', 'balasan terkirim: '.$m->error);
});
echo "Email masuk lolos.\n";
