@extends('publik.dasar')
@section('judul', 'Daftar pemasok')
@section('menu')<a href="{{ route('pemasok', $c->slug) }}">Masuk</a>@endsection
@section('isi')
<div><h1>Daftar menjadi pemasok</h1><p class="erp-redup">{{ $c->name }} akan memeriksa data ini sebelum membuka akses portal.</p></div>
<section class="erp-bidang"><form method="post" class="erp-isi pub-bentuk dua">@csrf
@foreach (['name' => ['Nama perusahaan', 'text', true], 'contact_person' => ['Nama kontak', 'text', true], 'email' => ['Email', 'email', true], 'phone' => ['Telepon', 'tel', true], 'npwp' => ['NPWP', 'text', false], 'city' => ['Kota', 'text', false]] as $k => [$l, $t, $r])<label><span class="erp-label">{{ $l }}</span><input type="{{ $t }}" class="erp-input" name="{{ $k }}" value="{{ old($k) }}" @required($r)></label>@endforeach
<label class="penuh"><span class="erp-label">Alamat</span><input class="erp-input" name="address" required value="{{ old('address') }}"></label>
<label class="penuh"><span class="erp-label">Barang atau jasa yang ditawarkan</span><textarea class="erp-input" name="vendor_profile" rows="4" required>{{ old('vendor_profile') }}</textarea></label>
<div class="penuh"><button class="erp-tombol utama">Kirim pendaftaran</button></div></form></section>
@endsection
