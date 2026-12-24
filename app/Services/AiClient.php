<?php

namespace App\Services;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Exceptions\BizException;
use App\Support\Tenant;
use GuzzleHttp\Client as Guzzle;

/** Satu pintu ke Claude, memakai kunci API milik perusahaan sendiri. */
class AiClient
{
    public static function ready(): bool
    {
        return (bool) Tenant::setting('ai.key');
    }

    public static function send(array $params, string $effort = 'medium', ?array $schema = null, int $timeout = 90): BetaMessage
    {
        if (! static::ready()) {
            throw new BizException('Isi dulu kunci API di Pengaturan > Perusahaan > Integrasi.');
        }
        $config = ['effort' => $effort] + ($schema ? ['format' => ['type' => 'json_schema', 'schema' => $schema]] : []);
        try {
            $http = app()->bound('ai.http') ? app('ai.http') : new Guzzle(['timeout' => $timeout]);
            $client = new Client(apiKey: Tenant::setting('ai.key'), requestOptions: ['transporter' => $http, 'maxRetries' => 1]);
            $answer = $client->beta->messages->create(...$params + [
                'maxTokens' => 16000,
                'model' => Tenant::setting('ai.model') ?: 'claude-opus-5-6',
                'outputConfig' => $config,
                'fallbacks' => [['model' => 'claude-opus-4-8']],
                'betas' => ['server-side-fallback-2026-07-01'],
            ]);
        } catch (APIStatusException $e) {
            throw new BizException(match ($e->getType()) {
                'authentication_error', 'permission_error' => 'Kunci API ditolak. Periksa lagi di Pengaturan.',
                'rate_limit_error', 'overloaded_error' => 'Layanan AI sedang ramai. Coba lagi sebentar.',
                'billing_error' => 'Saldo akun API habis.',
                'request_too_large' => 'Berkasnya terlalu besar untuk dibaca AI.',
                default => 'Layanan AI menolak permintaan ini.',
            });
        } catch (APIConnectionException) {
            throw new BizException('Layanan AI tidak bisa dihubungi dari server ini.');
        }
        match ($answer->stopReason) {
            'refusal' => throw new BizException('Permintaan ini tidak bisa dikerjakan AI.'),
            'schema_enforcement_failed' => throw new BizException('Jawaban AI tidak lengkap. Coba sekali lagi.'),
            'max_tokens', 'model_context_window_exceeded' => throw new BizException('Isinya terlalu panjang untuk sekali baca. Bagi menjadi beberapa bagian.'),
            default => null,
        };

        return $answer;
    }

    public static function text(BetaMessage $answer): string
    {
        $text = '';
        foreach ($answer->content as $block) {
            $block->type === 'text' && $text .= $block->text;
        }

        return trim($text);
    }

    public static function json(BetaMessage $answer): array
    {
        $j = json_decode(static::text($answer), true);

        return is_array($j) ? $j : throw new BizException('Jawaban AI tidak terbaca. Coba sekali lagi.');
    }
}
