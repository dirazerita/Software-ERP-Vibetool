@extends('cetak.dasar')
@php
    use App\Support\Rp;
@endphp
@section('judul', 'Kontrak')
@section('nomor')<b>{{ $k->number }}</b>@endsection
@section('isi')
<h2 style="font-size:14px;margin:0 0 8px">{{ $k->title }}</h2>
<table class="info">@foreach (array_filter(['Pihak pertama' => $c->legal_name ?: $c->name, 'Pihak kedua' => $k->partner?->name ?: $k->employee?->name, 'Berlaku' => collect([$k->starts_at?->format('d/m/Y'), $k->ends_at?->format('d/m/Y')])->filter()->implode(' sampai '), 'Nilai' => $k->value ? Rp::f($k->value) : null]) as $l => $v)<tr><td style="width:110px" class="redup">{{ $l }}</td><td><b>{{ $v }}</b></td></tr>@endforeach</table>
<div style="margin-top:14px;font-size:10.5px;line-height:1.6;white-space:pre-line">{{ $k->terms }}</div>
@if (! empty($lembarTtd))
<div style="page-break-before:always"></div>
<h2 style="font-size:14px;margin:0 0 4px">Lembar tanda tangan</h2><p class="redup">{{ $k->number }}, {{ $k->title }}</p>
@else
<table class="ttd"><tr><td>Pihak pertama<div class="ruang"></div>(.............................)</td><td></td><td>Pihak kedua<div class="ruang"></div>(.............................)</td></tr></table>
@endif
@endsection
