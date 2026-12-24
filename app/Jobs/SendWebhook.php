<?php

namespace App\Jobs;

use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\SafeUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;

class SendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public array $backoff = [30, 300, 1800];

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);
        $hook = $delivery ? Webhook::withoutGlobalScopes()->find($delivery->webhook_id) : null;
        if (! $hook || ! $hook->is_active) {
            return;
        }
        $delivery->increment('attempts');
        $body = json_encode($delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        try {
            SafeUrl::assert($hook->url);
            $response = Http::timeout(config('erp.http_timeout'))->withoutRedirecting()->withBody($body, 'application/json')->withHeaders([
                'X-ERP-Event' => $delivery->event,
                'X-ERP-Signature' => hash_hmac('sha256', $body, (string) $hook->secret),
            ])->post($hook->url);
            $delivery->update(['status_code' => $response->status(), 'response' => mb_substr($response->body(), 0, 500)]);
            $failed = $response->failed();
        } catch (\Throwable $e) {
            $delivery->update(['status_code' => 0, 'response' => mb_substr($e->getMessage(), 0, 500)]);
            $failed = true;
        }
        if ($failed && $this->job && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 1800);
        }
    }
}
