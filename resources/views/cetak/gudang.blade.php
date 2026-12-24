@extends('cetak.dasar')
@php
    use App\Support\Rp;
@endphp
@section('judul', ['ambil' => 'Daftar ambil barang', 'kemas' => 'Daftar kemas', 'simpan' => 'Daftar simpan ke rak'][$t->kind] ?? 'Tugas gudang')
@section('nomor')<b>{{ $t->number }}</b><br>{{ $t->document?->number }}@endsection
@section('isi')
<p>Gudang {{ $t->warehouse?->name }}. {{ $t->document?->partner?->name }} {{ $t->assignee ? 'Petugas: '.$t->assignee->name : '' }} {{ $t->courier ? 'Kurir: '.$t->courier.' '.$t->tracking_no : '' }}</p>
<table class="isi"><thead><tr><th>Rak</th><th>SKU</th><th>Barang</th><th>Lot/seri</th><th class="r">Jumlah</th><th>Satuan</th><th style="width:60px">Selesai</th></tr></thead><tbody>@foreach ($t->lines->sortBy(fn ($l) => $l->location?->code ?? 'zz') as $l)<tr><td><b>{{ $l->location?->code ?? '-' }}</b></td><td>{{ $l->product?->sku }}</td><td>{{ $l->product?->name }}</td><td>{{ $l->lot_number }}</td><td class="r">{{ Rp::n($l->qty, 4) }}</td><td>{{ $l->product?->unit?->name }}</td><td style="border:1px solid #a8a09a"></td></tr>@endforeach</tbody></table>
@endsection
