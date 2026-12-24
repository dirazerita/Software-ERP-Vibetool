<?php

namespace App\Services;

use App\Exceptions\BizException;
use App\Models\Document;
use App\Models\Warehouse;
use App\Support\Once;
use Illuminate\Support\Collection;

/** Dropship: pemasok mengirim langsung ke pelanggan. Barangnya lewat gudang titik singgah supaya HPP dan stok tetap benar. */
class DropshipService
{
    public static function warehouse(): Warehouse
    {
        return Warehouse::firstOrCreate(['kind' => 'dropship'], ['code' => 'DROP', 'name' => 'Kiriman langsung pemasok']);
    }

    /** Pesanan pembelian per pemasok untuk barang yang belum dikirim. @return Collection<int, Document> */
    public static function order(Document $so): Collection
    {
        if ($so->type !== 'pesanan_jual' || $so->status !== 'terbuka') {
            throw new BizException('Dropship dibuat dari pesanan penjualan yang berjalan.');
        }

        return Once::run($so, function () use ($so) {
            $taken = [];
            foreach (Document::where('type', 'pesanan_beli')->where('status', '!=', 'batal')->where('reference', $so->number)->get() as $po) {
                foreach ($po->meta['dropship']['baris'] ?? [] as $id => $qty) {
                    $taken[$id] = ($taken[$id] ?? 0) + $qty;
                }
            }
            $by = [];
            foreach ($so->lines()->with('product')->get() as $l) {
                $left = round($l->qty - max($l->qty_done, $taken[$l->id] ?? 0), 4);
                if ($l->product?->type !== 'stok' || $left <= 0) {
                    continue;
                }
                $vendor = $l->product->vendor_id ?: throw new BizException("Isi pemasok utama untuk {$l->product->name} dulu.");
                $by[$vendor][] = [$l, $left];
            }
            if (! $by) {
                throw new BizException('Semua barang di pesanan ini sudah dipesankan atau dikirim.');
            }
            $address = $so->ship_address ?: $so->partner?->address;
            $out = collect();
            foreach ($by as $vendor => $rows) {
                $out->push(DocumentService::create('pesanan_beli', [
                    'partner_id' => $vendor, 'warehouse_id' => static::warehouse()->id, 'branch_id' => $so->branch_id, 'reference' => $so->number, 'due_date' => $so->due_date,
                    'ship_address' => trim($so->partner?->name."\n".$address."\n".$so->partner?->phone), 'notes' => 'Kirim langsung ke pelanggan. Jangan sertakan faktur Anda di paketnya.',
                    'meta' => ['dropship' => ['pesanan' => $so->id, 'baris' => collect($rows)->mapWithKeys(fn ($r) => [$r[0]->id => $r[1]])->all()]],
                ], array_map(fn ($r) => ['product_id' => $r[0]->product_id, 'qty' => $r[1], 'unit_id' => $r[0]->unit_id], $rows)));
            }

            return $out;
        });
    }

    /** Pemasok sudah mengirim: catat penerimaan dan surat jalan sekaligus. */
    public static function shipped(Document $po, ?string $courier = null, ?string $tracking = null): Document
    {
        $drop = $po->meta['dropship'] ?? throw new BizException('Pesanan ini bukan dropship.');

        return Once::run($po, function () use ($po, $drop, $courier, $tracking) {
            $so = Document::findOrFail($drop['pesanan']);
            $in = DocumentService::submit(DocumentService::convert($po, 'penerimaan'), false);
            $got = [];
            foreach ($in->lines()->get() as $l) {
                $got[$l->product_id] = ($got[$l->product_id] ?? 0) + $l->qty;
            }
            $only = [];
            foreach ($so->lines()->whereIn('id', array_keys($drop['baris']))->get() as $l) {
                $take = min($l->qty - $l->qty_done, $got[$l->product_id] ?? 0);
                $take > 0 && $only[$l->id] = $take;
                $got[$l->product_id] = ($got[$l->product_id] ?? 0) - $take;
            }
            $sj = DocumentService::submit(DocumentService::convert($so, 'pengiriman', ['warehouse_id' => static::warehouse()->id, 'meta' => ['dropship' => ['pembelian' => $po->id]]], $only), false);
            if ($tracking || $courier) {
                CourierService::fromDocument($sj, $courier, $tracking);
            }

            return $sj;
        });
    }
}
