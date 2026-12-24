@extends('publik.dasar')
@section('judul', 'Rute '.$r->number)
@section('isi')
<div><h1>Rute {{ $r->number }}</h1><p class="erp-redup">{{ $r->date->format('d/m/Y') }}, berangkat {{ $r->start_time }}. {{ $r->vehicle?->plate }} {{ $r->employee?->name }}. {{ \App\Support\Rp::n($r->distance) }} km.</p></div>
@include('bagian.peta', ['awal' => ['lat' => $r->start_lat, 'lng' => $r->start_lng], 'titik' => $tujuan])
@if ($r->status === 'draft')<p class="pub-pesan erp-redup">Rute ini belum dimulai kantor.</p>@endif
@foreach ($tujuan as $s)
<section class="erp-bidang"><div class="erp-kepala"><h2>{{ $s->position }}. {{ $s->name }}</h2><span class="erp-lencana {{ ['terkirim' => 'baik', 'gagal' => 'buruk'][$s->status] ?? '' }}">{{ ['menunggu' => 'Perkiraan '.$s->eta, 'terkirim' => 'Terkirim', 'gagal' => 'Gagal'][$s->status] }}</span></div>
<div class="erp-isi pub-bentuk"><p>{{ $s->address }}</p><div class="pub-baris" style="justify-content:start">@if ($s->lat)<a class="erp-tombol" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&destination={{ $s->lat }},{{ $s->lng }}">Buka peta</a>@endif @if ($s->phone)<a class="erp-tombol" href="tel:{{ preg_replace('/[^\d+]/', '', $s->phone) }}">Telepon</a>@endif</div>
@if ($s->status === 'menunggu' && $r->status === 'jalan')<form method="post" action="{{ route('antar.lapor', [$r->token, $s->id]) }}" enctype="multipart/form-data" class="pub-bentuk">@csrf<label><span class="erp-label">Diterima oleh</span><input class="erp-input" name="penerima" maxlength="100"></label><label><span class="erp-label">Foto bukti (opsional)</span><input type="file" class="erp-input" name="foto" accept="image/*" capture="environment"></label><label><span class="erp-label">Catatan, atau alasan bila gagal</span><input class="erp-input" name="catatan" maxlength="300"></label><div class="pub-baris" style="justify-content:start"><button class="erp-tombol utama" name="hasil" value="terkirim">Terkirim</button><button class="erp-tombol bahaya" name="hasil" value="gagal">Gagal</button></div></form>@elseif ($s->done_at)<p class="erp-kecil erp-redup">{{ $s->done_at->format('H:i') }} {{ $s->received_by }} {{ $s->note }}</p>@endif</div></section>
@endforeach
@endsection
