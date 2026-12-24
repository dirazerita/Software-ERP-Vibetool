@extends('cetak.dasar')
@php
    use App\Support\Rp;
    $masuk = $p->type === 'terima';
@endphp
@section('judul', $masuk ? 'Kuitansi' : 'Bukti pembayaran')
@section('nomor')<b>{{ $p->number }}</b><br>{{ $p->date->format('d/m/Y') }}@endsection
@section('isi')
<table class="info"><tr><td style="width:110px" class="redup">{{ $masuk ? 'Terima dari' : 'Dibayar kepada' }}</td><td><b>{{ $p->partner?->name }}</b></td></tr><tr><td class="redup">Sejumlah</td><td><i>{{ ucfirst(Rp::terbilang($p->amount)) }} {{ $p->currency === 'IDR' ? 'rupiah' : $p->currency }}</i></td></tr><tr><td class="redup">Untuk</td><td>{{ $p->allocations->map(fn ($a) => $a->document?->number)->filter()->implode(', ') ?: $p->notes }}</td></tr><tr><td class="redup">Cara bayar</td><td>{{ \App\Services\PaymentService::METHODS[$p->method] ?? $p->method }} {{ $p->reference ?: $p->giro_number }}</td></tr></table>
<p style="font-size:17px;font-weight:bold;border:1px solid #0f766e;display:inline-block;padding:6px 14px">{{ Rp::f($p->amount, $p->currency) }}</p>
<table class="ttd"><tr><td></td><td></td><td>{{ $c->city }}, {{ $p->date->format('d/m/Y') }}<div class="ruang"></div>(.............................)</td></tr></table>
@endsection
