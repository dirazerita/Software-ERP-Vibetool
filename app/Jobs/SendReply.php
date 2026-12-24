<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\ConversationMessage;
use App\Services\InboxService;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Throwable;

/** Mengirim balasan kotak masuk. Tidak dicoba ulang sendiri supaya pelanggan tidak menerima pesan ganda. */
class SendReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $messageId) {}

    public function handle(): void
    {
        $m = ConversationMessage::withoutGlobalScopes()->find($this->messageId);
        if (! $m || $m->status !== 'antre') {
            return;
        }
        Tenant::run(Company::find($m->company_id), function () use ($m) {
            try {
                $m->update(['external_id' => InboxService::deliver($m), 'status' => 'terkirim', 'error' => null]);
            } catch (Throwable $e) {
                $m->update(['status' => 'gagal', 'error' => mb_substr($e instanceof RequestException ? 'Ditolak saluran, kode '.$e->response->status().'.' : $e->getMessage(), 0, 250)]);
            }
        });
    }
}
