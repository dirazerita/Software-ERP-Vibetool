<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceItem;
use Carbon\Carbon;

/** Shopee Open Platform v2. */
class Shopee extends Driver
{
    public static function needs(): array
    {
        return ['id', 'key'];
    }

    protected function base(): string
    {
        return static::conf('sandbox') ? 'https://openplatform.sandbox.test-stable.shopee.sg' : 'https://partner.shopeemobile.com';
    }

    public static function sign(string $partner, string $key, string $path, int $time, string $token = '', string $shop = ''): string
    {
        return hash_hmac('sha256', $partner.$path.$time.$token.$shop, $key);
    }

    /** Parameter umum selalu di alamat, juga untuk POST. */
    protected function query(string $path, bool $public = false): array
    {
        $t = time();
        $token = $public ? '' : (string) $this->shop->access_token;
        $shop = $public ? '' : (string) $this->shop->external_id;

        return array_filter(['partner_id' => static::conf('id'), 'timestamp' => $t, 'access_token' => $token, 'shop_id' => $shop, 'sign' => static::sign(static::conf('id'), static::conf('key'), $path, $t, $token, $shop)], fn ($v) => $v !== '');
    }

    protected function call(string $method, string $path, array $data = [], bool $public = false): array
    {
        $q = $this->query($path, $public);
        $r = $method === 'GET' ? $this->http()->get($this->base().$path, $q + $data) : $this->http()->asJson()->post($this->base().$path.'?'.http_build_query($q), $data);
        $j = $r->json() ?? [];
        if ($r->failed() || ! empty($j['error'])) {
            $this->fail('Shopee: '.($j['message'] ?? $j['error'] ?? $r->status()));
        }

        return $j;
    }

    public function authUrl(string $callback, string $state): string
    {
        $path = '/api/v2/shop/auth_partner';

        return $this->base().$path.'?'.http_build_query($this->query($path, true) + ['redirect' => $callback.'?state='.$state]);
    }

    public function exchange(array $query): array
    {
        $shop = (int) ($query['shop_id'] ?? 0) ?: $this->fail('Shopee tidak mengirim nomor toko.');
        $j = $this->call('POST', '/api/v2/auth/token/get', ['code' => (string) ($query['code'] ?? ''), 'partner_id' => (int) static::conf('id'), 'shop_id' => $shop], true);

        return [['external_id' => (string) $shop, 'name' => 'Shopee '.$shop] + $this->tokens($j)];
    }

    public function refresh(): array
    {
        return $this->tokens($this->call('POST', '/api/v2/auth/access_token/get', ['refresh_token' => $this->shop->refresh_token, 'partner_id' => (int) static::conf('id'), 'shop_id' => (int) $this->shop->external_id], true));
    }

    protected function tokens(array $j): array
    {
        return ['access_token' => $j['access_token'], 'refresh_token' => $j['refresh_token'], 'expires_at' => now()->addSeconds((int) ($j['expire_in'] ?? 14400)), 'refresh_expires_at' => now()->addDays(30)];
    }

    public function orders(Carbon $from, Carbon $to): iterable
    {
        // Shopee membatasi satu permintaan paling lama 15 hari.
        for ($a = $from->copy(); $a < $to; $a = $b) {
            $b = $a->copy()->addDays(14)->min($to);
            $cursor = '';
            do {
                $r = $this->call('GET', '/api/v2/order/get_order_list', ['time_range_field' => 'update_time', 'time_from' => $a->timestamp, 'time_to' => $b->timestamp, 'page_size' => 50, 'cursor' => $cursor])['response'] ?? [];
                $sn = array_column($r['order_list'] ?? [], 'order_sn');
                if ($sn) {
                    $d = $this->call('GET', '/api/v2/order/get_order_detail', ['order_sn_list' => implode(',', $sn), 'response_optional_fields' => 'buyer_username,recipient_address,item_list,total_amount,estimated_shipping_fee,actual_shipping_fee,pay_time']);
                    foreach ($d['response']['order_list'] ?? [] as $o) {
                        yield $this->order($o);
                    }
                }
                $cursor = $r['next_cursor'] ?? '';
            } while (! empty($r['more']) && $cursor !== '');
        }
    }

    protected function order(array $o): array
    {
        return [
            'nomor' => $o['order_sn'], 'status' => match ($o['order_status']) {
                'CANCELLED', 'IN_CANCEL' => 'batal', 'UNPAID' => 'lewat', default => 'bayar'
            },
            'tanggal' => $this->time($o['create_time']), 'pembeli' => $o['buyer_username'] ?? null, 'alamat' => $o['recipient_address']['full_address'] ?? null,
            'ongkir' => (float) (($o['actual_shipping_fee'] ?? 0) ?: ($o['estimated_shipping_fee'] ?? 0)), 'potongan' => 0,
            'baris' => array_map(fn ($i) => ['sku' => ($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? ''), 'nama' => trim($i['item_name'].' '.($i['model_name'] ?? '')), 'qty' => (float) $i['model_quantity_purchased'], 'harga' => (float) (($i['model_discounted_price'] ?? 0) ?: ($i['model_original_price'] ?? 0))], $o['item_list'] ?? []),
        ];
    }

    public function items(): iterable
    {
        $offset = 0;
        do {
            $r = $this->call('GET', '/api/v2/product/get_item_list', ['offset' => $offset, 'page_size' => 50, 'item_status' => 'NORMAL'])['response'] ?? [];
            $ids = array_column($r['item'] ?? [], 'item_id');
            $info = $ids ? ($this->call('GET', '/api/v2/product/get_item_base_info', ['item_id_list' => implode(',', $ids)])['response']['item_list'] ?? []) : [];
            foreach ($info as $i) {
                if (empty($i['has_model'])) {
                    yield ['item' => (string) $i['item_id'], 'varian' => '0', 'gudang' => null, 'sku' => $i['item_sku'] ?? '', 'nama' => $i['item_name'] ?? ''];

                    continue;
                }
                foreach ($this->call('GET', '/api/v2/product/get_model_list', ['item_id' => $i['item_id']])['response']['model'] ?? [] as $m) {
                    yield ['item' => (string) $i['item_id'], 'varian' => (string) $m['model_id'], 'gudang' => null, 'sku' => ($m['model_sku'] ?? '') ?: ($i['item_sku'] ?? ''), 'nama' => trim(($i['item_name'] ?? '').' '.($m['model_name'] ?? ''))];
                }
            }
            $offset = $r['next_offset'] ?? 0;
        } while (! empty($r['has_next_page']));
    }

    public function push(MarketplaceItem $item, int $qty): void
    {
        $r = $this->call('POST', '/api/v2/product/update_stock', ['item_id' => (int) $item->item_id, 'stock_list' => [['model_id' => (int) $item->variant_id, 'seller_stock' => [['stock' => $qty]]]]]);
        if ($bad = $r['response']['failure_list'][0] ?? null) {
            $this->fail('Shopee: '.($bad['failed_reason'] ?? 'stok ditolak'));
        }
    }
}
