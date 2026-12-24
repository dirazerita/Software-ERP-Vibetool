@extends('cetak.dasar')
@php
    use App\Support\Rp;
@endphp
@section('judul', 'Tanda terima faktur')
@section('nomor')<b>{{ $r->number }}</b><br>{{ $r->date->format('d/m/Y') }}@endsection
@section('isi')
<p>Telah diterima faktur asli dari <b>{{ $c->name }}</b> oleh <b>{{ $r->partner?->name }}</b>:</p>
<table class="isi"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Jatuh tempo</th><th class="r">Sisa tagihan</th></tr></thead><tbody>@foreach ($docs as $d)<tr><td>{{ $d->number }}</td><td>{{ $d->date->format('d/m/Y') }}</td><td>{{ $d->due_date?->format('d/m/Y') }}</td><td class="r">{{ Rp::f($d->total - $d->paid, $d->currency) }}</td></tr>@endforeach<tr><td colspan="3"><b>Jumlah</b></td><td class="r"><b>{{ Rp::f($docs->sum(fn ($d) => $d->total - $d->paid)) }}</b></td></tr></tbody></table>
@if ($r->collect_date)<p>Pembayaran diambil tanggal <b>{{ $r->collect_date->format('d/m/Y') }}</b>.</p>@endif
<table class="ttd"><tr><td>Yang menyerahkan<div class="ruang"></div>(.............................)</td><td></td><td>Yang menerima<div class="ruang"></div>(.............................)</td></tr></table>
@endsection
