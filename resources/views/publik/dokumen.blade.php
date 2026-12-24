@extends('publik.dasar')
@php
    use App\Support\Rp;
    $sisa = $doc->total - $doc->paid;
    $m = fn ($v) => Rp::f($v, $doc->currency);
@endphp
@section('judul', \App\Services\DocumentService::label($doc->type).' '.$doc->number)
@section('isi')
<div class="pub-baris"><div><h1>{{ \App\Services\DocumentService::label($doc->type) }} {{ $doc->number }}</h1><p class="erp-redup">Kepada: {{ $doc->partner?->name }}, {{ $doc->date->format('d/m/Y') }}@if ($doc->due_date), {{ $doc->type === 'faktur_jual' ? 'jatuh tempo' : ($doc->type === 'penawaran' ? 'berlaku sampai' : 'dibutuhkan') }} {{ $doc->due_date->format('d/m/Y') }}@endif</p></div><a class="erp-tombol" href="{{ route('dokumen.unduh', $doc->token) }}">Unduh PDF</a></div>
<section class="erp-bidang"><div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Barang/jasa</th><th class="kanan">Jumlah</th><th class="kanan">Harga</th><th class="kanan">Total</th></tr></thead><tbody>@foreach ($doc->lines as $l)<tr><td>{{ $l->description }}</td><td class="kanan">{{ Rp::n($l->qty, 4) }} {{ $l->unit?->name }}</td><td class="kanan">{{ Rp::n($l->price) }}{{ $l->discount ? ' (-'.Rp::n($l->discount).'%)' : '' }}</td><td class="kanan">{{ Rp::n($l->subtotal) }}</td></tr>@endforeach</tbody></table></div>
<div class="erp-isi" style="max-width:24rem;margin-left:auto">@foreach (['Subtotal' => $doc->subtotal, 'Potongan' => -$doc->discount_total, 'Uang muka' => -$doc->dp_applied, 'Pajak' => $doc->tax_total, 'Ongkos kirim' => $doc->shipping] as $k => $v)@if ($k === 'Subtotal' || abs($v) > .004)<div class="erp-total erp-kecil"><span class="erp-redup">{{ $k }}</span><span>{{ $m($v) }}</span></div>@endif @endforeach<div class="erp-total besar"><span>Total</span><span>{{ $m($doc->total) }}</span></div>@if ($doc->type === 'faktur_jual' && $doc->paid > 0)<div class="erp-total"><span class="erp-redup">Sudah dibayar</span><span>{{ $m($doc->paid) }}</span></div><div class="erp-total"><b>Sisa</b><b>{{ $m($sisa) }}</b></div>@endif</div></section>
@if ($doc->notes)<p style="white-space:pre-line">{{ $doc->notes }}</p>@endif @if ($doc->terms)<p class="erp-redup erp-kecil" style="white-space:pre-line">{{ $doc->terms }}</p>@endif
@if ($doc->type === 'faktur_jual')
    @if ($doc->status === 'selesai')<p class="pub-pesan erp-baik">Faktur ini sudah lunas. Terima kasih.</p>@elseif ($bisaBayar)<form method="post" action="{{ route('dokumen.bayar', $doc->token) }}">@csrf<button class="erp-tombol utama">Bayar {{ $m($sisa) }} sekarang</button></form>@endif
@elseif ($doc->type === 'penawaran')
    @if (! empty($doc->meta['jawaban']))<p class="pub-pesan {{ $doc->meta['jawaban'] === 'terima' ? 'erp-baik' : 'erp-buruk' }}">Penawaran ini sudah {{ $doc->meta['jawaban'] === 'terima' ? 'disetujui' : 'ditolak' }} oleh {{ $doc->meta['oleh'] ?? '' }}.</p>
    @elseif ($doc->status === 'terbuka')<section class="erp-bidang"><form method="post" action="{{ route('dokumen.jawab', $doc->token) }}" class="erp-isi pub-bentuk">@csrf<label><span class="erp-label">Nama Anda</span><input class="erp-input" name="nama" required maxlength="100"></label><label><span class="erp-label">Catatan (opsional)</span><textarea class="erp-input" name="catatan" rows="2" maxlength="1000"></textarea></label><div class="pub-baris" style="justify-content:start"><button class="erp-tombol utama" name="jawaban" value="terima">Setujui penawaran</button><button class="erp-tombol bahaya" name="jawaban" value="tolak">Tolak</button></div></form></section>@endif
@endif
@endsection
