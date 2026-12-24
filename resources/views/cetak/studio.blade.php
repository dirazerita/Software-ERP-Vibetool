@extends('cetak.dasar')
@php($S = \App\Services\StudioService::class)
@section('judul', $m->name)
@section('nomor')<b>{{ $r->number }}</b><br>{{ $r->created_at->format('d/m/Y') }}@if ($r->status)<br>{{ $r->status }}@endif @endsection
@section('isi')
<table class="info">@foreach ($m->fields as $f)@continue(in_array($f['jenis'], ['tabel', 'foto', 'berkas'], true))<tr><td style="width:150px" class="redup">{{ $f['label'] }}</td><td><b>{!! nl2br(e($S::show($f, $r->data[$f['key']] ?? null) ?: '-')) !!}</b></td></tr>@endforeach</table>
@foreach ($m->fields as $f)@continue($f['jenis'] !== 'tabel')<h2 style="font-size:12px;margin:14px 0 4px">{{ $f['label'] }}</h2><table class="isi"><thead><tr>@foreach ($f['kolom'] as $k)<th class="{{ in_array($k['jenis'], $S::NUMERIC, true) ? 'r' : '' }}">{{ $k['label'] }}</th>@endforeach</tr></thead><tbody>@foreach ($r->data[$f['key']] ?? [] as $row)<tr>@foreach ($f['kolom'] as $k)<td class="{{ in_array($k['jenis'], $S::NUMERIC, true) ? 'r' : '' }}">{{ $S::show($k, $row[$k['key']] ?? null) }}</td>@endforeach</tr>@endforeach</tbody></table>@endforeach
@endsection
