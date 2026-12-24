<?php

namespace App\Services;

use App\Jobs\SendOutbox;
use App\Jobs\SendWebhook;
use App\Models\Activity;
use App\Models\Automation;
use App\Models\OutboxMessage;
use App\Models\Task;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/** Aturan "jika terjadi X maka lakukan Y", plus webhook keluar. */
class AutomationService
{
    /** Data yang bisa memicu otomasi: tabel => nama tampilan. */
    public const ENTITIES = [
        'documents' => 'Dokumen jual/beli', 'payments' => 'Pembayaran', 'partners' => 'Pelanggan & pemasok', 'products' => 'Produk', 'leads' => 'Prospek (CRM)',
        'tickets' => 'Tiket', 'tasks' => 'Tugas proyek', 'service_orders' => 'Servis lapangan', 'production_orders' => 'Perintah produksi', 'quality_checks' => 'Pemeriksaan mutu',
        'leave_requests' => 'Pengajuan cuti', 'expense_claims' => 'Klaim biaya', 'applicants' => 'Pelamar', 'contracts' => 'Kontrak', 'stock_entries' => 'Transaksi stok', 'studio_records' => 'Aplikasi Studio',
    ];

    public const EVENTS = ['dibuat' => 'Dibuat', 'diubah' => 'Diubah', 'diposting' => 'Diposting', 'dibatalkan' => 'Dibatalkan'];

    /** Pilihan peristiwa untuk formulir otomasi dan webhook. */
    public static function eventOptions(): array
    {
        $out = [];
        foreach (self::ENTITIES as $table => $label) {
            foreach (self::EVENTS as $event => $name) {
                if (in_array($event, ['diposting', 'dibatalkan'], true) && ! in_array($table, ['documents', 'payments'], true)) {
                    continue;
                }
                $out["$table.$event"] = $label.': '.strtolower($name);
            }
        }

        return $out;
    }

    protected static array $cache = [];

    protected static bool $running = false;

    public static function flush(): void
    {
        static::$cache = [];
    }

    public static function fire(Model $model, string $event): void
    {
        $company = $model->company_id ?? null;
        $table = $model->getTable();
        if (in_array($table, ['automations', 'webhooks'], true)) {
            static::flush();
        }
        if (! $company || ! isset(self::ENTITIES[$table]) || static::$running) {
            return;
        }
        $rules = static::$cache[$company] ??= [
            'automations' => Automation::withoutGlobalScopes()->where('company_id', $company)->where('is_active', true)->get(),
            'webhooks' => Webhook::withoutGlobalScopes()->where('company_id', $company)->where('is_active', true)->get(),
        ];
        $key = "$table.$event";
        foreach ($rules['webhooks'] as $hook) {
            if (in_array($key, $hook->events ?? [], true) || in_array('*', $hook->events ?? [], true)) {
                $delivery = WebhookDelivery::create(['webhook_id' => $hook->id, 'event' => $key, 'payload' => ['event' => $key, 'waktu' => now()->toIso8601String(), 'data' => static::payload($model)]]);
                SendWebhook::dispatch($delivery->id)->afterCommit();
            }
        }
        foreach ($rules['automations'] as $rule) {
            if ($rule->event !== $key || ! static::matches($rule, $model, $event)) {
                continue;
            }
            static::$running = true;
            try {
                static::act($rule, $model);
                $rule->forceFill(['run_count' => $rule->run_count + 1, 'last_run_at' => now()])->saveQuietly();
            } catch (\Throwable $e) {
                // Otomasi yang salah atur tidak boleh menggagalkan transaksi pengguna.
                Log::warning('Otomasi gagal: '.$rule->name, ['error' => $e->getMessage()]);
            } finally {
                static::$running = false;
            }
        }
    }

    /** Isi webhook dan API: tanpa token atau rahasia. */
    public static function payload(Model $model): array
    {
        return collect($model->attributesToArray())->except(['token', 'portal_token', 'secret', 'pin'])->all() + ['label' => method_exists($model, 'label') ? $model->label() : null];
    }

    protected static function matches(Automation $rule, Model $model, string $event): bool
    {
        if (! $rule->field) {
            return true;
        }
        // Untuk "diubah", aturan hanya kena saat kolom itu yang berubah.
        if ($event === 'diubah' && ! $model->wasChanged($rule->field)) {
            return false;
        }
        $actual = $model->getAttribute($rule->field);
        $wanted = $rule->value;

        return match ($rule->operator) {
            '!=' => (string) $actual !== (string) $wanted,
            '>' => (float) $actual > (float) $wanted,
            '>=' => (float) $actual >= (float) $wanted,
            '<' => (float) $actual < (float) $wanted,
            '<=' => (float) $actual <= (float) $wanted,
            'berisi' => str_contains(strtolower((string) $actual), strtolower((string) $wanted)),
            default => (string) $actual === (string) $wanted,
        };
    }

    /** Ganti {kolom} di teks dengan nilai data. */
    public static function fill(?string $text, Model $model): string
    {
        return preg_replace_callback('/\{([a-z_.]+)\}/', function ($m) use ($model) {
            if ($m[1] === 'label') {
                return $model->label();
            }
            if (in_array($m[1], ['token', 'portal_token', 'secret', 'pin'], true)) {
                return '';
            }
            $value = data_get($model, $m[1]);

            return match (true) {
                $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
                is_float($value) => Rp::n($value),
                is_scalar($value) => (string) $value,
                default => '',
            };
        }, (string) $text);
    }

    protected static function act(Automation $rule, Model $model): void
    {
        $p = $rule->params ?? [];
        $text = static::fill($p['pesan'] ?? $rule->name.': {label}', $model);
        switch ($rule->action) {
            case 'notifikasi':
                $users = User::whereHas('companies', fn ($q) => $q->where('companies.id', $model->company_id)->when($p['role_id'] ?? null, fn ($q, $r) => $q->where('company_user.role_id', $r)))->get();
                foreach ($users as $user) {
                    Notification::make()->title($rule->name)->body($text)->info()->sendToDatabase($user);
                }
                break;
            case 'aktivitas':
                Activity::create(['company_id' => $model->company_id, 'subject_type' => $model::class, 'subject_id' => $model->getKey(), 'title' => mb_substr($text, 0, 200), 'kind' => 'tugas', 'due_at' => now()->addDays((int) ($p['hari'] ?? 1)), 'user_id' => $p['user_id'] ?? auth()->id()]);
                break;
            case 'tugas':
                Task::create(['company_id' => $model->company_id, 'title' => mb_substr($text, 0, 200), 'project_id' => $p['project_id'] ?? null, 'due_date' => now()->addDays((int) ($p['hari'] ?? 1))]);
                break;
            case 'email':
            case 'whatsapp':
                $to = $rule->action === 'email'
                    ? ($p['tujuan'] ?? null ?: ($model->email ?? $model->partner?->email ?? $model->contact_email ?? null))
                    : ($p['tujuan'] ?? null ?: ($model->whatsapp ?? $model->partner?->whatsapp ?? $model->phone ?? null));
                $to && static::queue($rule->action, $to, $rule->name, $text, $model);
                break;
            case 'isi_kolom':
                if (! empty($p['kolom']) && ! in_array($p['kolom'], ['id', 'company_id', 'status', 'total', 'paid', 'journal_id'], true)) {
                    $model->newQueryWithoutScopes()->whereKey($model->getKey())->first()?->update([$p['kolom'] => $p['nilai'] ?? null]);
                }
                break;
        }
    }

    public static function queue(string $channel, string $to, ?string $subject, string $body, ?Model $related = null, ?int $campaignId = null): OutboxMessage
    {
        $message = OutboxMessage::create([
            'company_id' => $related->company_id ?? Tenant::id(), 'channel' => $channel, 'recipient' => $to, 'subject' => $subject, 'body' => $body,
            'related_type' => $related ? $related::class : null, 'related_id' => $related?->getKey(), 'campaign_id' => $campaignId,
        ]);
        SendOutbox::dispatch($message->id)->afterCommit();

        return $message;
    }
}
