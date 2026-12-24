@php
    use App\Erp\DocumentResource;
    use App\Services\DocumentService;
    use App\Support\Rp;
    $m = fn ($v) => Rp::f($v, $doc->currency);
    $nada = ['terbuka' => 'baik', 'selesai' => 'baik', 'menunggu' => 'awas', 'ditolak' => 'buruk', 'batal' => 'buruk'][$doc->status] ?? '';
    $sisa = in_array($doc->type, ['faktur_jual', 'faktur_beli']) ? round($doc->total - $doc->paid, 2) : null;
    $pakaiLot = $doc->lines->contains(fn ($l) => $l->lot_number || $l->expired_at);
    $lanjut = in_array($doc->type, ['pesanan_jual', 'pesanan_beli']);
@endphp
<x-filament-panels::page>
    <div class="space-y-4">
        <section class="erp-bidang">
            <div class="erp-kepala"><h2>{{ DocumentService::label($doc->type) }}{{ $doc->is_dp ? ' uang muka' : '' }}</h2><span class="erp-lencana {{ $nada }}">{{ config('erp.statuses')[$doc->status] ?? $doc->status }}</span></div>
            <dl class="erp-rinci erp-isi">
                @foreach (array_filter([
                    ($doc->type === 'permintaan_beli' || $doc->type === 'rfq') ? 'Pemasok' : (DocumentService::config($doc->type)['side'] === 'jual' ? 'Pelanggan' : 'Pemasok') => $doc->partner?->name, 'Tanggal' => $doc->date->format('d/m/Y'), (in_array($doc->type, ['faktur_jual', 'faktur_beli']) ? 'Jatuh tempo' : ($doc->type === 'penawaran' ? 'Berlaku sampai' : 'Dibutuhkan')) => $doc->due_date?->format('d/m/Y'),
                    'Gudang' => $doc->warehouse?->name, 'Referensi' => $doc->reference, 'Sales' => $doc->salesperson?->name, 'Diminta oleh' => $doc->employee?->name, 'Cabang' => $doc->branch?->name, 'Proyek' => $doc->project?->name, 'Nomor faktur pajak' => $doc->tax_number, 'e-Faktur' => ['draft' => 'Dikirim ke DJP', 'diproses' => 'Diproses DJP', 'disetujui' => 'Disetujui DJP', 'ditolak' => 'Ditolak DJP', 'batal' => 'Dibatalkan'][$doc->tax_status] ?? null, 'Saluran' => $doc->channel, 'Kode promo' => $doc->promo_code, 'Kurs' => $doc->currency !== 'IDR' ? '1 '.$doc->currency.' = '.Rp::f($doc->rate) : null, 'Dibuat oleh' => $doc->user?->name,
                ]) as $l => $v)<div><dt>{{ $l }}</dt><dd>{{ $v }}</dd></div>@endforeach
                @foreach (['Alamat kirim' => $doc->ship_address, 'Catatan' => $doc->notes, 'Syarat dan ketentuan' => $doc->terms] as $l => $v)@if ($v)<div class="lebar"><dt>{{ $l }}</dt><dd>{{ $v }}</dd></div>@endif @endforeach
            </dl>
        </section>

        <section class="erp-bidang">
            <div class="erp-gulung"><table class="erp-tabel">
                <thead><tr><th>Barang/jasa</th><th class="kanan">Jumlah</th>@if ($lanjut)<th class="kanan">{{ $doc->type === 'pesanan_jual' ? 'Terkirim' : 'Diterima' }}</th><th class="kanan">Ditagih</th>@endif @if ($pakaiLot)<th>Lot/seri</th>@endif @if ($priced)<th class="kanan">Harga</th><th class="kanan">Disk</th><th>Pajak</th><th class="kanan">Jumlah</th>@endif</tr></thead>
                <tbody>@foreach ($doc->lines as $l)
                    <tr><td>@if ($l->product)<span class="erp-redup">{{ $l->product->sku }}</span> @endif{{ $l->description }}</td><td class="kanan">{{ Rp::n($l->qty, 4) }} {{ $l->unit?->name }}</td>
                        @if ($lanjut)<td class="kanan {{ $l->qty_done < $l->qty ? 'erp-awas' : 'erp-baik' }}">{{ Rp::n($l->qty_done, 4) }}</td><td class="kanan">{{ Rp::n($l->qty_billed, 4) }}</td>@endif
                        @if ($pakaiLot)<td>{{ $l->lot_number }}{{ $l->expired_at ? ' (exp '.$l->expired_at->format('d/m/Y').')' : '' }}</td>@endif
                        @if ($priced)<td class="kanan">{{ Rp::n($l->price) }}</td><td class="kanan">{{ $l->discount ? Rp::n($l->discount).'%' : '' }}</td><td>{{ $l->tax?->code }}</td><td class="kanan">{{ Rp::n($l->subtotal) }}</td>@endif</tr>
                @endforeach</tbody>
            </table></div>
            @if ($priced)
                <div class="border-t border-[var(--erp-garis)] p-4"><div class="ml-auto max-w-sm text-sm">
                    @foreach (['Subtotal' => $doc->subtotal, 'Potongan' => -$doc->discount_total, 'Uang muka dipakai' => -$doc->dp_applied, 'Pajak'.($doc->tax_inclusive ? ' (termasuk)' : '') => $doc->tax_total, 'Ongkos kirim' => $doc->shipping] as $l => $v)@if ($l === 'Subtotal' || abs($v) > 0.004)<div class="erp-total"><span class="erp-redup">{{ $l }}</span><span>{{ $m($v) }}</span></div>@endif @endforeach
                    <div class="erp-total besar border-t border-[var(--erp-garis)] pt-2"><span>Total</span><span>{{ $m($doc->total) }}</span></div>
                    @if ($sisa !== null && $doc->status !== 'draft')<div class="erp-total"><span class="erp-redup">Sudah dibayar</span><span>{{ $m($doc->paid) }}</span></div><div class="erp-total font-semibold {{ $sisa > 0 ? 'erp-awas' : 'erp-baik' }}"><span>Sisa</span><span>{{ $m($sisa) }}</span></div>@endif
                </div></div>
            @endif
        </section>

        @include('bagian.setuju', ['record' => $doc])

        @if ($bids->isNotEmpty())
            <section class="erp-bidang"><div class="erp-kepala"><h2>Penawaran pemasok</h2></div><div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Barang</th>@foreach ($bids as $b)<th class="kanan">{{ $b->partner?->name }}</th>@endforeach</tr></thead><tbody>
                @foreach ($doc->lines as $l)
                    @php($harga = $bids->mapWithKeys(fn ($b) => [$b->id => $b->submitted_at ? (float) $b->lines->firstWhere('document_line_id', $l->id)?->price : null])) @php($murah = $harga->filter()->min())
                    <tr><td>{{ $l->description }} ({{ Rp::n($l->qty) }} {{ $l->unit?->name }})</td>@foreach ($bids as $b)<td class="kanan {{ $harga[$b->id] && $harga[$b->id] == $murah ? 'erp-baik font-semibold' : '' }}">{{ $harga[$b->id] ? Rp::n($harga[$b->id]) : '-' }}</td>@endforeach</tr>
                @endforeach
                <tr class="tebal"><td>Total</td>@foreach ($bids as $b)<td class="kanan">{{ $b->submitted_at ? Rp::n($b->total) : 'Belum menjawab' }}</td>@endforeach</tr>
                <tr><td>Waktu kirim</td>@foreach ($bids as $b)<td class="kanan">{{ $b->lead_days ? $b->lead_days.' hari' : '' }}</td>@endforeach</tr>
                <tr><td>Tautan isi harga</td>@foreach ($bids as $b)<td class="kanan"><a href="{{ route('vendor.penawaran', $b->token) }}" target="_blank">Buka</a></td>@endforeach</tr>
                <tr><td></td>@foreach ($bids as $b)<td class="kanan">@if ($b->status === 'dipilih')<span class="erp-lencana baik">Dipilih</span>@elseif ($b->submitted_at && $doc->status === 'terbuka')<button type="button" class="erp-tombol utama" wire:click="awardBid({{ $b->id }})" wire:confirm="Pilih {{ $b->partner?->name }} dan buat pesanan pembelian?">Pilih</button>@endif</td>@endforeach</tr>
            </tbody></table></div></section>
        @endif

        @if ($doc->source || $children->isNotEmpty() || $payments->isNotEmpty())
            <section class="erp-bidang"><div class="erp-kepala"><h2>Dokumen terkait</h2></div><div class="erp-gulung"><table class="erp-tabel"><tbody>
                @foreach (collect([$doc->source])->filter()->merge($children) as $d)<tr><td>{{ DocumentService::label($d->type) }}</td><td>@if (DocumentResource::for($d->type)::canViewAny())<a href="{{ DocumentResource::link($d) }}">{{ $d->number }}</a>@else{{ $d->number }}@endif</td><td>{{ $d->date->format('d/m/Y') }}</td><td><span class="erp-lencana">{{ config('erp.statuses')[$d->status] ?? $d->status }}</span></td><td class="kanan">{{ $d->total ? Rp::f($d->total, $d->currency) : '' }}</td></tr>@endforeach
                @foreach ($payments as $p)<tr><td>Pembayaran {{ \App\Services\PaymentService::METHODS[$p->method] ?? $p->method }}</td><td>{{ $p->number }}</td><td>{{ $p->date->format('d/m/Y') }}</td><td><span class="erp-lencana {{ $p->status === 'posted' ? 'baik' : '' }}">{{ $p->status === 'posted' ? 'Diposting' : ucfirst($p->status) }}</span></td><td class="kanan">{{ Rp::f($p->allocations->sum('amount'), $p->currency) }}</td></tr>@endforeach
            </tbody></table></div></section>
        @endif
        @if ($journals->isNotEmpty() && \App\Support\Perm::can('akuntansi'))<details class="erp-bidang"><summary class="erp-kepala cursor-pointer"><h2>Jurnal</h2><span class="erp-redup erp-kecil">{{ $journals->count() }} jurnal</span></summary>@include('bagian.jurnal')</details>@endif
        <livewire:catatan :kelas="$doc::class" :nomor="$doc->id" :modul="$this->getResource()::permModule()" />
    </div>
</x-filament-panels::page>
