@extends('publik.dasar')
@section('judul', $m->name)
@section('isi')
<div><h1>{{ $m->name }}</h1>@if ($m->public_note)<p class="erp-redup" style="white-space:pre-line">{{ $m->public_note }}</p>@endif</div>
<form method="post" class="pub-bentuk">@csrf
<input type="text" name="situs_web" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
@foreach ($m->fields as $f)@continue(! $f['publik'])
@php($nama = 'isi['.$f['key'].']') @php($lama = old('isi.'.$f['key'], \App\Services\StudioService::initial($f)))
@if ($f['jenis'] === 'banyak')<fieldset><legend class="erp-label">{{ $f['label'] }}@if ($f['wajib']) *@endif</legend>@foreach ($f['pilihan'] as $p)<label class="pub-baris" style="justify-content:start"><input type="checkbox" name="{{ $nama }}[]" value="{{ $p }}" @checked(in_array($p, (array) $lama, true))> {{ $p }}</label>@endforeach</fieldset>
@elseif ($f['jenis'] === 'ya_tidak')<label class="pub-baris" style="justify-content:start"><input type="checkbox" name="{{ $nama }}" value="1" @checked($lama)> {{ $f['label'] }}</label>
@else<label><span class="erp-label">{{ $f['label'] }}@if ($f['wajib']) *@endif</span>
@if ($f['jenis'] === 'paragraf')<textarea class="erp-input" name="{{ $nama }}" rows="4" maxlength="20000" @required($f['wajib'])>{{ $lama }}</textarea>
@elseif ($f['jenis'] === 'pilihan')<select class="erp-input" name="{{ $nama }}" @required($f['wajib'])><option value=""></option>@foreach ($f['pilihan'] as $p)<option @selected($lama === $p)>{{ $p }}</option>@endforeach</select>
@else<input class="erp-input" name="{{ $nama }}" value="{{ $lama }}" type="{{ ['angka' => 'number', 'uang' => 'number', 'persen' => 'number', 'tanggal' => 'date', 'waktu' => 'datetime-local', 'jam' => 'time'][$f['jenis']] ?? 'text' }}" @if (in_array($f['jenis'], ['angka', 'uang', 'persen'], true)) step="any" @else maxlength="255" @endif @required($f['wajib'])>@endif
@if ($f['bantuan'])<span class="erp-redup erp-kecil">{{ $f['bantuan'] }}</span>@endif</label>@endif
@endforeach
<div><button class="erp-tombol utama">Kirim</button></div></form>
@endsection
