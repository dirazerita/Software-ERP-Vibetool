@extends('publik.dasar')
@section('judul', 'Tiket '.$t->number)
@section('isi')
<div><h1>{{ $t->subject }}</h1><p class="erp-redup">Tiket {{ $t->number }}, {{ $t->created_at->format('d/m/Y H:i') }} <span class="erp-lencana {{ $t->resolved_at ? 'baik' : 'awas' }}">{{ ucfirst($t->status) }}</span></p></div>
<section class="erp-bidang erp-isi"><p style="white-space:pre-line">{{ $t->description }}</p></section>
@foreach ($pesan as $c)<section class="erp-bidang erp-isi" @if ($c->user_id) style="border-color:var(--erp-utama)" @endif><b>{{ $c->user?->name ?? $c->author_name }}</b> <span class="erp-redup erp-kecil">{{ $c->created_at->format('d/m/Y H:i') }}</span><p style="white-space:pre-line">{{ $c->body }}</p></section>@endforeach
@if ($t->resolved_at && ! $t->rating)<form method="post" class="erp-bidang erp-isi">@csrf<p><b>Seberapa puas Anda dengan bantuan kami?</b></p><div class="pub-baris" style="justify-content:start;margin-top:.5rem">@foreach ([1 => 'Buruk', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat baik'] as $n => $l)<button class="erp-tombol" name="nilai" value="{{ $n }}">{{ $l }}</button>@endforeach</div></form>@elseif ($t->rating)<p class="erp-redup">Nilai Anda: {{ $t->rating }} dari 5.</p>@endif
<form method="post" class="pub-bentuk">@csrf<label><span class="erp-label">{{ $t->resolved_at ? 'Masih ada masalah? Balas untuk membuka lagi tiket ini.' : 'Balas' }}</span><textarea class="erp-input" name="pesan" rows="3" required></textarea></label><div><button class="erp-tombol utama">Kirim balasan</button></div></form>
@endsection
