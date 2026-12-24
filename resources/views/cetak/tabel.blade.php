@extends('cetak.dasar')
@php($c = \App\Support\Tenant::require())
@section('judul', $title)
@section('nomor'){{ $sub }}<br><span class="redup">Dicetak {{ now()->format('d/m/Y H:i') }}</span>@endsection
@section('isi')
<table class="isi"><thead><tr>@foreach ($head as $i => $h)<th class="{{ ($right[$i] ?? false) ? 'r' : '' }}">{{ $h }}</th>@endforeach</tr></thead><tbody>@foreach ($rows as $r)<tr>@foreach ($r as $i => $v)<td class="{{ ($right[$i] ?? false) ? 'r' : '' }}">{{ is_scalar($v) ? $v : '' }}</td>@endforeach</tr>@endforeach</tbody></table>
@endsection
