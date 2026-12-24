<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\CourierRate;
use App\Models\Document;
use App\Models\Shipment;
use App\Support\Rp;
use App\Support\Tenant;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** Kurir: bandingkan tarif, simpan resi, dan lacak otomatis. Tarif sendiri selalu bisa dipakai; Biteship dan RajaOngkir memakai kunci milik perusahaan. */
class CourierService
{
    public const PROVIDERS = ['biteship' => 'Biteship', 'rajaongkir' => 'RajaOngkir (Komerce)'];

    public const STATUS = ['draft' => 'Belum dikirim', 'siap' => 'Kurir dipilih', 'dikirim' => 'Di jalan', 'masalah' => 'Bermasalah', 'terkirim' => 'Sampai', 'batal' => 'Batal'];

    /** Kurir yang ditanyakan bila tidak diatur lain. */
    protected const COURIERS = ['biteship' => 'jne,sicepat,jnt,anteraja,tiki,pos,ninja,lion,idexpress', 'rajaongkir' => 'jne:sicepat:jnt:tiki:pos:lion:ninja:ide:sap'];

    public static function provider(): ?string
    {
        $p = (string) Tenant::setting('shipping.provider');

        return isset(self::PROVIDERS[$p]) && filled(Tenant::setting('shipping.key')) ? $p : null;
    }

    protected static function call(string $method, string $path, array $data = []): array
    {
        $key = trim((string) Tenant::setting('shipping.key'));
        $http = Http::timeout(config('erp.http_timeout'))->acceptJson();
        try {
            $r = static::provider() === 'biteship'
                ? $http->withHeaders(['Authorization' => $key])->{$method}('https://api.biteship.com/v1/'.$path, $data)
                : $http->withHeaders(['key' => $key])->when($method === 'post', fn ($h) => $h->asForm())->{$method}('https://rajaongkir.komerce.id/api/v1/'.$path, $data);
        } catch (Throwable) {
            throw new BizException('Layanan kurir tidak bisa dihubungi. Coba lagi nanti.');
        }
        if ($r->status() === 401) {
            throw new BizException('Kunci layanan kurir ditolak. Periksa lagi di Pengaturan.');
        }
        if ($r->failed() && $r->status() !== 404) {
            throw new BizException('Layanan kurir menolak: '.mb_substr((string) ($r->json('error') ?? $r->json('meta.message') ?? $r->status()), 0, 200));
        }

        return $r->failed() ? [] : ($r->json() ?? []);
    }

    /** Cari daerah di layanan kurir. @return array<int, array{id: string, nama: string}> */
    public static function areas(string $text): array
    {
        if (blank($text)) {
            return [];
        }
        $rows = static::provider() === 'biteship'
            ? array_map(fn ($a) => ['id' => (string) $a['id'], 'nama' => $a['name'] ?? $a['id']], static::call('get', 'maps/areas', ['countries' => 'ID', 'input' => $text, 'type' => 'single'])['areas'] ?? [])
            : array_map(fn ($a) => ['id' => (string) $a['id'], 'nama' => $a['label'] ?? $a['id']], static::call('get', 'destination/domestic-destination', ['search' => $text, 'limit' => 10, 'offset' => 0])['data'] ?? []);

        return array_values($rows);
    }

    protected static function origin(): string
    {
        $saved = Tenant::setting('shipping.origin');

        return Cache::remember('asal-kurir:'.Tenant::id().':'.static::provider().':'.md5((string) $saved), now()->addDays(7), fn () => static::areas((string) ($saved ?: Tenant::require()->city))[0]['id'] ?? throw new BizException('Isi dulu daerah asal kiriman di Pengaturan > Perusahaan > Integrasi.'));
    }

    /** Berat yang ditagih kurir: terbesar antara berat asli dan berat volume. */
    public static function billable(Shipment $s): float
    {
        return max((float) $s->weight, round((float) $s->length * (float) $s->width * (float) $s->height / 6000, 2), 0.1);
    }

    /** Tarif dari tabel sendiri. */
    protected static function own(Shipment $s): array
    {
        $city = mb_strtolower(trim((string) $s->city));
        $from = mb_strtolower(trim((string) Tenant::require()->city));
        $kg = static::billable($s);
        $out = [];
        foreach (CourierRate::where('is_active', true)->get() as $r) {
            if ($city === '' || mb_strtolower(trim($r->destination)) !== $city || ($r->origin && mb_strtolower(trim($r->origin)) !== $from)) {
                continue;
            }
            // Kelebihan sampai 300 gram biasanya tidak dihitung satu kilo penuh.
            $units = max((float) $r->min_kg, 1, floor($kg) + ($kg - floor($kg) > 0.3 ? 1 : 0));
            $out[] = ['kurir' => $r->courier, 'kode' => mb_strtolower($r->courier), 'layanan' => $r->service, 'harga' => round($r->first_kg + ($units - 1) * ($r->next_kg ?: $r->first_kg), 2), 'lama' => $r->etd, 'dari' => 'sendiri'];
        }

        return $out;
    }

    protected static function remote(Shipment $s): array
    {
        if (! $provider = static::provider()) {
            return [];
        }
        if (! $s->destination_ref) {
            $area = static::areas((string) ($s->destination_label ?: $s->city))[0] ?? throw new BizException('Daerah tujuan tidak dikenal layanan kurir. Tulis kecamatan dan kotanya.');
            $s->update(['destination_ref' => $area['id'], 'destination_label' => $area['nama']]);
        }
        $gram = (int) ceil(static::billable($s) * 1000);
        $want = Tenant::setting('shipping.couriers');
        if ($provider === 'biteship') {
            $value = (int) round((float) $s->document?->total) ?: 10000;
            $rows = static::call('post', 'rates/couriers', ['origin_area_id' => static::origin(), 'destination_area_id' => $s->destination_ref, 'couriers' => $want ? str_replace([' ', ':'], ['', ','], $want) : self::COURIERS['biteship'],
                'items' => [['name' => $s->number, 'value' => $value, 'quantity' => 1, 'weight' => $gram] + array_filter(['length' => (int) $s->length, 'width' => (int) $s->width, 'height' => (int) $s->height])]])['pricing'] ?? [];

            return array_map(fn ($r) => ['kurir' => $r['courier_name'] ?? strtoupper($r['courier_code']), 'kode' => $r['courier_code'], 'layanan' => $r['courier_service_name'] ?? $r['courier_service_code'], 'harga' => (float) $r['price'], 'lama' => $r['duration'] ?? null, 'dari' => $provider], $rows);
        }
        $rows = static::call('post', 'calculate/domestic-cost', ['origin' => static::origin(), 'destination' => $s->destination_ref, 'weight' => $gram, 'courier' => $want ? str_replace([' ', ','], ['', ':'], $want) : self::COURIERS['rajaongkir'], 'price' => 'lowest'])['data'] ?? [];

        return array_map(fn ($r) => ['kurir' => $r['name'], 'kode' => $r['code'], 'layanan' => $r['service'], 'harga' => (float) $r['cost'], 'lama' => $r['etd'] ?? null, 'dari' => $provider], $rows);
    }

    /** Semua tarif, urut termurah. */
    public static function compare(Shipment $s): array
    {
        $rows = Cache::remember('tarif:'.$s->id.':'.md5(json_encode($s->only(['city', 'destination_label', 'weight', 'length', 'width', 'height'])).static::provider()), now()->addMinutes(10), fn () => array_merge(static::own($s), static::remote($s)));
        usort($rows, fn ($a, $b) => $a['harga'] <=> $b['harga']);

        return $rows;
    }

    /** Pilihan untuk formulir. Kuncinya menunjuk ke hasil perbandingan di server, bukan harga dari layar. */
    public static function options(Shipment $s): array
    {
        try {
            $rows = static::compare($s);
        } catch (BizException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();
            $rows = static::own($s);
        }

        return collect($rows)->mapWithKeys(fn ($r) => [static::hash($r) => $r['kurir'].' '.$r['layanan'].', '.Rp::f($r['harga']).($r['lama'] ? ', '.$r['lama'] : '')])->all();
    }

    protected static function hash(array $r): string
    {
        return substr(sha1(json_encode([$r['kode'], $r['layanan'], $r['harga'], $r['dari']])), 0, 16);
    }

    public static function choose(Shipment $s, string $key): void
    {
        $r = collect(static::compare($s))->first(fn ($r) => static::hash($r) === $key) ?? throw new BizException('Tarif ini sudah berubah. Bandingkan lagi.');
        $s->update(['courier' => $r['kode'], 'courier_name' => $r['kurir'], 'service' => $r['layanan'], 'cost' => $r['harga'], 'provider' => $r['dari'], 'status' => 'siap']);
    }

    public static function send(Shipment $s, string $tracking): void
    {
        $s->update(['tracking_no' => strtoupper(trim($tracking)), 'status' => 'dikirim', 'history' => [...($s->history ?? []), ['waktu' => now()->format('Y-m-d H:i'), 'ket' => 'Diserahkan ke kurir']]]);
    }

    public static function mark(Shipment $s, string $status, string $why): void
    {
        $s->update(['status' => $status, 'delivered_at' => $status === 'terkirim' ? now() : $s->delivered_at, 'history' => [...($s->history ?? []), ['waktu' => now()->format('Y-m-d H:i'), 'ket' => $why]]]);
    }

    /** Buat kiriman dari surat jalan, lengkap dengan berat barangnya. */
    public static function fromDocument(Document $d, ?string $courier = null, ?string $tracking = null): Shipment
    {
        $p = $d->partner;

        return Shipment::create([
            'document_id' => $d->id, 'partner_id' => $p?->id, 'date' => $d->date, 'recipient' => $p?->contact_person ?: $p?->name, 'phone' => $p?->phone ?: $p?->whatsapp, 'address' => $d->ship_address ?: $p?->address, 'city' => $p?->city,
            'weight' => static::weight($d) ?: 1, 'courier' => $courier ? mb_strtolower($courier) : null, 'courier_name' => $courier, 'tracking_no' => $tracking ? strtoupper(trim($tracking)) : null, 'status' => $tracking ? 'dikirim' : 'draft',
        ]);
    }

    public static function weight(Document $d): float
    {
        return round($d->lines()->with('product')->get()->sum(fn ($l) => $l->qty * $l->factor * (float) $l->product?->weight), 3);
    }

    public static function tidy(array $data): array
    {
        // Tujuan berubah, jadi kode daerahnya dicari ulang.
        if (array_key_exists('city', $data)) {
            $data['destination_ref'] = null;
        }

        return $data;
    }

    /** Lacak satu resi lewat layanan yang tersambung. */
    public static function track(Shipment $s): string
    {
        $provider = static::provider() ?? throw new BizException('Pelacakan otomatis perlu akun Biteship atau RajaOngkir. Isi kuncinya di Pengaturan > Perusahaan > Integrasi.');
        $code = $s->courier ?: mb_strtolower((string) $s->courier_name);
        if ($provider === 'biteship') {
            $r = static::call('get', 'trackings/'.rawurlencode($s->tracking_no).'/couriers/'.rawurlencode($code));
            $rows = array_map(fn ($h) => ['waktu' => mb_substr(str_replace('T', ' ', (string) ($h['updated_at'] ?? '')), 0, 16), 'ket' => $h['note'] ?? $h['status'] ?? ''], $r['history'] ?? []);
            $state = Str::snake((string) ($r['status'] ?? ''));
            $status = match (true) {
                $state === 'delivered' => 'terkirim',
                in_array($state, ['returned', 'rejected', 'return_in_transit', 'on_hold', 'courier_not_found', 'disposed', 'cancelled'], true) => 'masalah',
                default => 'dikirim',
            };
        } else {
            $r = static::call('post', 'track/waybill', ['awb' => $s->tracking_no, 'courier' => $code] + ($s->phone ? ['last_phone_number' => substr(preg_replace('/\D/', '', $s->phone), -5)] : []))['data'] ?? [];
            $rows = array_map(fn ($h) => ['waktu' => trim(($h['manifest_date'] ?? '').' '.mb_substr($h['manifest_time'] ?? '', 0, 5)), 'ket' => trim(($h['manifest_description'] ?? '').' '.($h['city_name'] ?? ''))], $r['manifest'] ?? []);
            $status = ! empty($r['delivered']) ? 'terkirim' : (preg_match('/retur|return|gagal|problem/i', (string) ($r['delivery_status']['status'] ?? $r['summary']['status'] ?? '')) ? 'masalah' : 'dikirim');
        }
        $s->checked_at = now();
        if (! $r) {
            $s->save();
            throw new BizException('Resi belum ditemukan. Biasanya baru muncul beberapa jam setelah diserahkan.');
        }
        usort($rows, fn ($a, $b) => $a['waktu'] <=> $b['waktu']);
        $s->update(['history' => $rows ?: $s->history, 'status' => $status, 'delivered_at' => $status === 'terkirim' ? ($s->delivered_at ?? now()) : null]);

        return 'Status kiriman: '.self::STATUS[$status].'.';
    }

    /** Pelacakan berkala: tiap resi paling cepat tiga jam sekali. */
    public static function trackAll(): int
    {
        if (! static::provider()) {
            return 0;
        }
        $n = 0;
        foreach (Shipment::whereIn('status', ['dikirim', 'masalah'])->whereNotNull('tracking_no')->where('date', '>=', now()->subDays(45)->format('Y-m-d'))->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subHours(3)))->orderBy('checked_at')->limit(30)->get() as $s) {
            try {
                static::track($s);
                $n++;
            } catch (BizException) {
                // Satu resi yang belum ada tidak menghentikan yang lain.
            }
        }

        return $n;
    }
}
