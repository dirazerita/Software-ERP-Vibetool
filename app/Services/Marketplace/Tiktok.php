<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceItem;
use Carbon\Carbon;

/** TikTok Shop Partner API. Di Indonesia, API yang sama juga melayani toko Tokopedia. */
class Tiktok extends Driver
{
    protected const BASE = 'https://open-api.tiktokglobalshop.com';

    protected const AUTH = 'https://auth.tiktok-shops.com/api/v2/token/';

    public static function needs(): array
    {
        return ['id', 'key', 'service'];
    }

    /** Badan permintaan ikut ditandatangani persis seperti yang dikirim. */
    public static function sign(string $secret, string $path, array $query, string $body = ''): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query);
        $text = $path;
        foreach ($query as $k => $v) {
            $text .= $k.$v;
        }

        return hash_hmac('sha256', $secret.$text.$body.$secret, $secret);
    }

    protected function call(string $method, string $path, array $query = [], ?array $body = null, ?string $token = null): array
    {
        $raw = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $query += ['app_key' => static::conf('id'), 'timestamp' => (string) time()] + ($this->shop?->cipher ? ['shop_cipher' => $this->shop->cipher] : []);
        $query['sign'] = static::sign(static::conf('key'), $path, $query, $raw);
        $http = $this->http()->withHeaders(['x-tts-access-token' => $token ?? (string) $this->shop?->access_token, 'Content-Type' => 'application/json']);
        $url = self::BASE.$path.'?'.http_build_query($query);
        $r = $method === 'GET' ? $http->get($url) : $http->withBody($raw, 'application/json')->post($url);
        $j = $r->json() ?? [];
        if ($r->failed() || ($j['code'] ?? -1) !== 0) {
            $this->fail('Tokopedia & Shop: '.($j['message'] ?? $r->status()));
        }

        return $j['data'] ?? [];
    }

    public function authUrl(string $callback, string $state): string
    {
        // Alamat kembali diambil dari pengaturan aplikasi di Partner Center.
        return 'https://services.tiktokshop.com/open/authorize?'.http_build_query(['service_id' => static::conf('service'), 'state' => $state]);
    }

    protected function token(string $which, array $data): array
    {
        $r = $this->http()->get(self::AUTH.$which, ['app_key' => static::conf('id'), 'app_secret' => static::conf('key')] + $data);
        $j = $r->json() ?? [];
        if ($r->failed() || ($j['code'] ?? -1) !== 0) {
            $this->fail('Tokopedia & Shop: '.($j['message'] ?? $r->status()));
        }
        $d = $j['data'];

        return ['access_token' => $d['access_token'], 'refresh_token' => $d['refresh_token'], 'expires_at' => $this->time($d['access_token_expire_in']), 'refresh_expires_at' => $this->time($d['refresh_token_expire_in'])];
    }

    public function exchange(array $query): array
    {
        $t = $this->token('get', ['auth_code' => (string) ($query['code'] ?? ''), 'grant_type' => 'authorized_code']);
        $shops = $this->call('GET', '/authorization/202309/shops', [], null, $t['access_token'])['shops'] ?? [];

        return array_map(fn ($s) => ['external_id' => (string) $s['id'], 'name' => $s['name'] ?? 'Toko '.$s['id'], 'cipher' => $s['cipher'] ?? null] + $t, $shops);
    }

    public function refresh(): array
    {
        return $this->token('refresh', ['refresh_token' => $this->shop->refresh_token, 'grant_type' => 'refresh_token']);
    }

    public function orders(Carbon $from, Carbon $to): iterable
    {
        $page = '';
        do {
            $d = $this->call('POST', '/order/202309/orders/search', ['page_size' => 50, 'sort_field' => 'create_time', 'sort_order' => 'ASC'] + ($page !== '' ? ['page_token' => $page] : []), ['update_time_ge' => $from->timestamp, 'update_time_lt' => $to->timestamp]);
            foreach ($d['orders'] ?? [] as $o) {
                yield $this->order($o);
            }
            $page = $d['next_page_token'] ?? '';
        } while ($page !== '');
    }

    protected function order(array $o): array
    {
        // Satu baris berarti satu barang, jadi barang yang sama dijumlahkan.
        $lines = [];
        foreach ($o['line_items'] ?? [] as $i) {
            // Potongan dari platform diganti ke penjual, jadi yang mengurangi harga hanya potongan penjual.
            $price = isset($i['original_price']) ? (float) $i['original_price'] - (float) ($i['seller_discount'] ?? 0) : (float) ($i['sale_price'] ?? 0);
            $k = $i['sku_id'].'|'.$price;
            $lines[$k] ??= ['sku' => $i['seller_sku'] ?? '', 'nama' => trim(($i['product_name'] ?? '').' '.($i['sku_name'] ?? '')), 'qty' => 0, 'harga' => $price];
            $lines[$k]['qty']++;
        }

        return [
            'nomor' => (string) $o['id'], 'status' => match ($o['status'] ?? '') {
                'CANCELLED' => 'batal', 'UNPAID', 'ON_HOLD' => 'lewat', default => 'bayar'
            },
            'tanggal' => $this->time($o['create_time']), 'pembeli' => $o['buyer_nickname'] ?? ($o['recipient_address']['name'] ?? null), 'alamat' => $o['recipient_address']['full_address'] ?? null,
            'ongkir' => (float) ($o['payment']['shipping_fee'] ?? 0), 'potongan' => 0, 'baris' => array_values($lines),
        ];
    }

    public function items(): iterable
    {
        $page = '';
        do {
            $d = $this->call('POST', '/product/202502/products/search', ['page_size' => 100] + ($page !== '' ? ['page_token' => $page] : []), ['status' => 'ACTIVATE']);
            foreach ($d['products'] ?? [] as $p) {
                foreach ($p['skus'] ?? [] as $s) {
                    yield ['item' => (string) $p['id'], 'varian' => (string) $s['id'], 'gudang' => $s['inventory'][0]['warehouse_id'] ?? null, 'sku' => $s['seller_sku'] ?? '', 'nama' => $p['title'] ?? ''];
                }
            }
            $page = $d['next_page_token'] ?? '';
        } while ($page !== '');
    }

    public function push(MarketplaceItem $item, int $qty): void
    {
        $d = $this->call('POST', "/product/202309/products/{$item->item_id}/inventory/update", [], ['skus' => [['id' => $item->variant_id, 'inventory' => [array_filter(['warehouse_id' => $item->external_warehouse]) + ['quantity' => $qty]]]]]);
        if ($bad = $d['errors'][0] ?? null) {
            $this->fail('Tokopedia & Shop: '.($bad['message'] ?? 'stok ditolak'));
        }
    }

    public static function chatty(): bool
    {
        return true;
    }

    public function chats(Carbon $since, ?string $only = null): iterable
    {
        $page = '';
        do {
            $d = $only ? ['conversations' => [['id' => $only]]] : $this->call('GET', '/customer_service/202309/conversations', ['page_size' => 20] + ($page !== '' ? ['page_token' => $page] : []));
            foreach ($d['conversations'] ?? [] as $c) {
                $last = $c['latest_message']['create_time'] ?? null;
                if ($last && $this->time($last) < $since) {
                    return;
                }
                $rows = $this->call('GET', "/customer_service/202309/conversations/{$c['id']}/messages", ['page_size' => 10, 'sort_order' => 'DESC', 'sort_field' => 'create_time'])['messages'] ?? [];
                $out = [];
                $name = collect($c['participants'] ?? [])->firstWhere('role', 'BUYER')['nickname'] ?? null;
                foreach (array_reverse($rows) as $m) {
                    $buyer = ($m['sender']['role'] ?? '') === 'BUYER';
                    $buyer && $name ??= $m['sender']['nickname'] ?? null;
                    if (in_array($m['sender']['role'] ?? '', ['BUYER', 'CUSTOMER_SERVICE', 'SHOP'], true) && $this->time($m['create_time']) >= $since) {
                        $out[] = ['id' => (string) $m['id'], 'teks' => static::text($m['type'] ?? '', (string) ($m['content'] ?? '')), 'arah' => $buyer ? 'masuk' : 'keluar', 'waktu' => $this->time($m['create_time'])];
                    }
                }
                yield ['id' => (string) $c['id'], 'nama' => $name, 'pesan' => $out];
            }
            $page = $only ? '' : ($d['next_page_token'] ?? '');
        } while ($page !== '');
    }

    protected static function text(string $type, string $content): string
    {
        $j = json_decode($content, true) ?: [];

        return match ($type) {
            'TEXT' => (string) ($j['content'] ?? $content), 'ORDER_CARD' => 'Pesanan '.($j['order_id'] ?? ''), 'PRODUCT_CARD' => 'Produk '.($j['product_id'] ?? ''), default => '['.strtolower($type).']',
        };
    }

    public function say(string $conversation, string $text): ?string
    {
        return $this->call('POST', "/customer_service/202606/conversations/$conversation/messages", [], ['type' => 'TEXT', 'content' => json_encode(['content' => $text], JSON_UNESCAPED_UNICODE), 'sender_role' => 'CUSTOMER_SERVICE'])['message_id'] ?? null;
    }
}
