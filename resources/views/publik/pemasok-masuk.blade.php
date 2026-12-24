@extends('publik.dasar')
@section('judul', 'Portal pemasok')
@section('isi')
<div><h1>Portal pemasok</h1><p class="erp-redup">Lihat pesanan, isi penawaran, dan kirim faktur ke {{ $c->name }}.</p></div>
<section class="erp-bidang" style="max-width:28rem"><div class="erp-isi pub-bentuk">
@if (session('minta'))
<form method="post" action="{{ route('pemasok.masuk', $c->slug) }}" class="pub-bentuk">@csrf<input type="hidden" name="email" value="{{ old('email') }}"><label><span class="erp-label">Kode dari email</span><input class="erp-input" name="kode" required maxlength="6" inputmode="numeric" autocomplete="one-time-code" autofocus></label><div><button class="erp-tombol utama">Masuk</button></div></form>
<form method="post" action="{{ route('pemasok.kode', $c->slug) }}">@csrf<input type="hidden" name="email" value="{{ old('email') }}"><button class="erp-tombol">Kirim ulang kode</button></form>
@else
<form method="post" action="{{ route('pemasok.kode', $c->slug) }}" class="pub-bentuk">@csrf<label><span class="erp-label">Email yang terdaftar</span><input type="email" class="erp-input" name="email" required value="{{ old('email') }}"></label><div><button class="erp-tombol utama">Kirim kode masuk</button></div></form>
@endif
@if ($daftar)<p class="erp-kecil">Belum menjadi pemasok? <a href="{{ route('pemasok.daftar', $c->slug) }}">Daftar di sini</a></p>@endif
</div></section>
@endsection
