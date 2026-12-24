<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceItem;
use Carbon\Carbon;

/** Lazada Open Platform, wilayah Indonesia. */
class Lazada extends Driver
{
    protected const API = 'https://api.lazada.co.id/rest';

    protected const AUTH = 'https://auth.lazada.com/rest';

    public static function needs(): array
    {
        return ['id', 'key'];
    }

    /** Alamat ditandatangani tanpa awalan /rest, hasilnya huruf besar. */
    public static function sign(string $secret, string $path, array $params): string
    {
        unset($params['sign']);
        ksort($params);
        $text = $path;
        foreach ($params as $k => $v) {
            $text .= $v === '' || $v === null ? '' : $k.$v;
        }

        return strtoupper(hash_hmac('sha256', $text, $secret));
    }

    protected function call(string $method, string $path, array $data = [], bool $auth = false): array
    {
        $p = $data + ['app_key' => static::conf('id'), 'timestamp' => (string) (int) (microtime(true) * 1000), 'sign_method' => 'sha256'] + ($auth ? [] : ['access_token' => (string) $this->shop->access_token]);
        $p['sign'] = static::sign(static::conf('key'), $path, $p);
        $url = ($auth ? self::AUTH : self::API).$path;
        $r = $method === 'GET' ? $this->http()->get($url, $p) : $this->http()->asForm()->post($url, $p);
        $j = $r->json() ?? [];
        if ($r->failed() || (string) ($j['code'] ?? '0') !== '0') {
            $this->fail('Lazada: '.($j['detail'][0]['message'] ?? $j['message'] ?? $r->status()));
        }

        return $j;
    }

    public function authUrl(string $callback, string $state): string
    {
        return 'https://auth.lazada.com/oauth/authorize?'.http_build_query(['response_type' => 'code', 'force_auth' => 'true', 'redirect_uri' => $callback, 'client_id' => static::conf('id'), 'state' => $state]);
    }

    public function exchange(array $query): array
    {
        $j = $this->call('GET', '/auth/token/create', ['code' => (string) ($query['code'] ?? '')], true);
        $info = collect($j['country_user_info'] ?? [])->firstWhere('country', 'id') ?? ($j['country_user_info'][0] ?? []);
        $id = (string) ($info['seller_id'] ?? $j['account'] ?? '') ?: $this->fail('Lazada tidak mengirim nomor toko.');

        return [['external_id' => $id, 'name' => 'Lazada '.($j['account'] ?? $id)] + $this->tokens($j)];
    }

    public function refresh(): array
    {
        return $this->tokens($this->call('GET', '/auth/token/refresh', ['refresh_token' => $this->shop->refresh_token], true));
    }

    protected function tokens(array $j): array
    {
        return ['access_token' => $j['access_token'], 'refresh_token' => $j['refresh_token'], 'expires_at' => now()->addSeconds((int) $j['expires_in']), 'refresh_expires_at' => now()->addSeconds((int) ($j['refresh_expires_in'] ?? 0))];
    }

    public function orders(Carbon $from, Carbon $to): iterable
    {
        $offset = 0;
        do {
            $rows = $this->call('GET', '/orders/get', ['update_after' => $from->toIso8601String(), 'update_before' => $to->toIso8601String(), 'sort_by' => 'updated_at', 'sort_direction' => 'ASC', 'offset' => $offset, 'limit' => 50])['data']['orders'] ?? [];
            $lines = [];
            if ($rows) {
                foreach ($this->call('GET', '/orders/items/get', ['order_ids' => '['.implode(',', array_column($rows, 'order_id')).']'])['data'] ?? [] as $x) {
                    $lines[(string) $x['order_id']] = $x['order_items'] ?? [];
                }
            }
            foreach ($rows as $o) {
                yield $this->order($o, $lines[(string) $o['order_id']] ?? []);
            }
            $offset += count($rows);
        } while (count($rows) === 50);
    }

    protected function order(array $o, array $items): array
    {
        $lines = [];
        foreach ($items as $i) {
            if (in_array($i['status'] ?? '', ['canceled', 'cancelled'], true)) {
                continue;
            }
            $price = (float) $i['item_price'] - (float) ($i['voucher_seller'] ?? 0);
            $k = ($i['sku'] ?? '').'|'.$price;
            $lines[$k] ??= ['sku' => $i['sku'] ?? '', 'nama' => $i['name'] ?? '', 'qty' => 0, 'harga' => $price];
            $lines[$k]['qty']++;
        }
        $st = $o['statuses'] ?? [];
        $address = $o['address_shipping'] ?? [];

        return [
            'nomor' => (string) ($o['order_number'] ?? $o['order_id']), 'status' => $st && ! array_diff($st, ['canceled', 'cancelled']) ? 'batal' : (in_array('unpaid', $st, true) ? 'lewat' : 'bayar'),
            'tanggal' => Carbon::parse($o['created_at'])->setTimezone(config('app.timezone')), 'pembeli' => trim(($o['customer_first_name'] ?? '').' '.($o['customer_last_name'] ?? '')) ?: null,
            'alamat' => implode(', ', array_filter([$address['address1'] ?? null, $address['address5'] ?? null, $address['address4'] ?? null, $address['address3'] ?? null])) ?: null,
            'ongkir' => (float) ($o['shipping_fee'] ?? 0), 'potongan' => 0, 'baris' => array_values($lines),
        ];
    }

    public function items(): iterable
    {
        $offset = 0;
        do {
            $rows = $this->call('GET', '/products/get', ['filter' => 'all', 'limit' => 50, 'offset' => $offset])['data']['products'] ?? [];
            foreach ($rows as $p) {
                foreach ($p['skus'] ?? [] as $s) {
                    yield ['item' => (string) $p['item_id'], 'varian' => (string) $s['SkuId'], 'gudang' => null, 'sku' => $s['SellerSku'] ?? '', 'nama' => $p['attributes']['name'] ?? ''];
                }
            }
            $offset += count($rows);
        } while (count($rows) === 50 && $offset < 10000);
    }

    public function push(MarketplaceItem $item, int $qty): void
    {
        $x = fn ($v) => htmlspecialchars((string) $v, ENT_XML1);
        $this->call('POST', '/product/stock/sellable/update', ['payload' => "<Request><Product><Skus><Sku><ItemId>{$x($item->item_id)}</ItemId><SkuId>{$x($item->variant_id)}</SkuId><SellerSku>{$x($item->sku)}</SellerSku><SellableQuantity>$qty</SellableQuantity></Sku></Skus></Product></Request>"]);
    }

    public static function chatty(): bool
    {
        return true;
    }

    /** Lazada meminta percakapan baru diterima lewat kiriman (push), jadi yang ditarik hanya percakapan yang disebut. */
    public function chats(Carbon $since, ?string $only = null): iterable
    {
        if (! $only) {
            return;
        }
        $rows = $this->call('GET', '/im/message/list', ['session_id' => $only, 'start_time' => now()->getTimestampMs(), 'page_size' => 20])['data']['message_list'] ?? [];
        $out = [];
        foreach (array_reverse($rows) as $m) {
            $at = Carbon::createFromTimestampMs((int) $m['send_time'])->setTimezone(config('app.timezone'));
            $j = json_decode((string) ($m['content'] ?? ''), true) ?: [];
            if ($at >= $since && (int) ($m['status'] ?? 0) === 0) {
                $out[] = ['id' => (string) $m['message_id'], 'teks' => (string) ($j['txt'] ?? '[berkas]'), 'arah' => (int) ($m['from_account_type'] ?? 1) === 1 ? 'masuk' : 'keluar', 'waktu' => $at];
            }
        }
        $session = $this->call('GET', '/im/session/get', ['session_id' => $only])['data'] ?? [];
        yield ['id' => $only, 'nama' => $session['title'] ?? null, 'pesan' => $out];
    }

    public function say(string $conversation, string $text): ?string
    {
        return $this->call('POST', '/im/message/send', ['session_id' => $conversation, 'template_id' => '1', 'txt' => $text])['data']['message_id'] ?? null;
    }
}
