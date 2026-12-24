<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceItem;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Str;

/** Blibli Seller API. Toko tidak memakai halaman izin; penjual memberi API Seller Key dari Seller Center. */
class Blibli extends Driver
{
    protected const LIVE = 'https://api.blibli.com/v2';

    protected const TEST = 'https://seller-api-preprod.gdn-app.com/v2';

    public static function needs(): array
    {
        return ['id', 'key'];
    }

    public function authUrl(string $callback, string $state): string
    {
        $this->fail('Blibli dihubungkan dengan mengisi API Seller Key, bukan lewat halaman izin.');
    }

    public function exchange(array $query): array
    {
        $this->fail('Blibli dihubungkan dengan mengisi API Seller Key, bukan lewat halaman izin.');
    }

    public function refresh(): array
    {
        return ['expires_at' => now()->addYears(5)];
    }

    /** Tanda tangan opsional: HMAC-SHA256 atas metode, sidik isi, jenis isi, waktu, dan alamat. */
    public static function sign(string $secret, string $method, string $path, string $body, string $date): string
    {
        $path = str_replace('/mta/api/', '/mtaapi/api/', preg_replace('#^.*?/proxy#', '', $path));
        $text = $method === 'GET' ? "GET\n\n\n$date\n$path" : "$method\n".md5($body)."\napplication/json\n$date\n$path";

        return base64_encode(hash_hmac('sha256', $text, $secret, true));
    }

    protected function call(string $method, string $path, ?array $body = null): array
    {
        $o = $this->shop->options ?? [];
        $raw = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $date = now('Asia/Jakarta')->format('D M d H:i:s T Y');
        $query = ['requestId' => (string) Str::uuid(), 'storeId' => '10001', 'channelId' => $o['channel'] ?? static::conf('id'), 'username' => $o['username'] ?? '', 'storeCode' => $this->shop->external_id, 'businessPartnerCode' => $this->shop->external_id, 'merchantCode' => $this->shop->external_id];
        $http = $this->http()->withBasicAuth(static::conf('id'), static::conf('key'))->withHeaders(['Api-Seller-Key' => (string) $this->shop->access_token]);
        $path = '/proxy/seller/v1'.$path;
        if (($secret = static::conf('sign')) !== '') {
            $http->withHeaders(['Signature' => static::sign($secret, $method, $path, $raw, $date), 'Signature-Time' => $date]);
        }
        $url = (Tenant::setting('market.blibli.sandbox') ? self::TEST : self::LIVE).$path.'?'.http_build_query($query);
        $r = $method === 'GET' ? $http->get($url) : $http->withBody($raw, 'application/json')->send($method, $url);
        $j = $r->json() ?? [];
        if ($r->failed() || ($j['success'] ?? true) === false) {
            $why = $j['errorMessage'] ?? $j['message'] ?? $j['errors'] ?? $r->status();
            $this->fail('Blibli: '.(is_scalar($why) ? $why : json_encode($why)));
        }

        return $j;
    }

    /** Dipanggil sekali saat menghubungkan, supaya kunci yang salah langsung ketahuan. */
    public function check(): void
    {
        $this->call('POST', '/products/filter', ['paging' => ['page' => 0, 'size' => 1]]);
    }

    protected function pages(string $path, array $body, int $size): iterable
    {
        for ($page = 0; $page < 200; $page++) {
            $rows = $this->call('POST', $path, $body + ['paging' => ['page' => $page, 'size' => $size]])['content'] ?? [];
            yield from $rows;
            if (count($rows) < $size) {
                return;
            }
        }
    }

    public function orders(Carbon $from, Carbon $to): iterable
    {
        $range = ['start' => $from->getTimestampMs(), 'end' => $to->getTimestampMs()];
        $orders = [];
        // FP: sudah dibayar dan siap diproses. X: dibatalkan.
        foreach ([['FP', ['statusFPDateRange' => $range]], ['X', ['orderCreatedDateRange' => ['start' => $from->copy()->subDays(30)->getTimestampMs(), 'end' => $range['end']]]]] as [$status, $filter]) {
            foreach ($this->pages('/orders/packages/filter', ['filter' => ['orderItemStatuses' => [$status]] + $filter, 'sorting' => ['by' => $status === 'FP' ? 'statusFPUpdatedTimestamp' : 'createdDate', 'direction' => 'ASC']], 50) as $pack) {
                foreach ($pack['orderItems'] ?? [] as $i) {
                    $id = (string) $i['order']['id'];
                    $orders[$id] ??= ['nomor' => $id, 'status' => 'batal', 'tanggal' => Carbon::createFromTimestampMs((int) $i['order']['date'])->setTimezone(config('app.timezone')), 'pembeli' => $i['order']['customerFullName'] ?? null, 'alamat' => null, 'ongkir' => 0, 'potongan' => 0, 'baris' => []];
                    if (($i['order']['itemStatus'] ?? $status) !== 'X') {
                        $orders[$id]['status'] = 'bayar';
                        $price = (float) ($i['product']['finalPrice'] ?? $i['product']['price'] ?? 0);
                        $k = ($i['product']['sellerSku'] ?? $i['product']['blibliSku'] ?? '').'|'.$price;
                        $orders[$id]['baris'][$k] ??= ['sku' => $i['product']['sellerSku'] ?? '', 'nama' => $i['product']['itemName'] ?? '', 'qty' => 0, 'harga' => $price];
                        $orders[$id]['baris'][$k]['qty'] += (int) ($i['order']['quantity'] ?? 1);
                    }
                }
            }
        }
        foreach ($orders as $o) {
            yield ['baris' => array_values($o['baris'])] + $o;
        }
    }

    public function items(): iterable
    {
        foreach ($this->pages('/products/filter', [], 100) as $p) {
            $sku = $p['blibliSku'] ?? $p['itemSku'] ?? $p['gdnSku'] ?? null;
            $sku && yield ['item' => (string) $sku, 'varian' => '', 'gudang' => null, 'sku' => (string) ($p['sellerSku'] ?? $p['merchantSku'] ?? ''), 'nama' => $p['itemName'] ?? $p['productName'] ?? $p['name'] ?? ''];
        }
    }

    public function push(MarketplaceItem $item, int $qty): void
    {
        $this->call('PUT', '/products/'.rawurlencode($item->item_id).'/stock', ['availableStock' => $qty]);
    }
}
