@extends('publik.dasar')
@php
    use App\Support\Rp;
    $janji = $d->meta['pemasok']['janji'] ?? null;
@endphp
@section('judul', 'Pesanan '.$d->number)
@section('menu')<a href="{{ route('pemasok', $c->slug) }}">Semua pesanan</a>@endsection
@section('isi')
<div><h1>Pesanan {{ $d->number }}</h1><p class="erp-redup">{{ $d->date->format('d/m/Y') }}@if ($d->due_date), diminta tiba {{ $d->due_date->format('d/m/Y') }}@endif. <a href="{{ route('pemasok.cetak', [$c->slug, $d->id]) }}" target="_blank">Unduh PDF</a></p></div>
<section class="erp-bidang"><div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Barang</th><th class="kanan">Jumlah</th><th class="kanan">Diterima</th><th class="kanan">Harga</th><th class="kanan">Jumlah harga</th></tr></thead><tbody>@foreach ($d->lines as $l)<tr><td>{{ $l->description }}</td><td class="kanan">{{ Rp::n($l->qty) }} {{ $l->unit?->name }}</td><td class="kanan">{{ Rp::n($l->qty_done) }}</td><td class="kanan">{{ Rp::f($l->price, $d->currency) }}</td><td class="kanan">{{ Rp::f($l->total, $d->currency) }}</td></tr>@endforeach</tbody></table></div><p class="erp-isi kanan"><b>Total {{ Rp::f($d->total, $d->currency) }}</b></p></section>
@if ($d->status === 'terbuka')
<section class="erp-bidang"><div class="erp-kepala"><h2>{{ $janji ? 'Dikonfirmasi, dikirim '.date('d/m/Y', strtotime($janji)) : 'Konfirmasi pesanan' }}</h2></div><form method="post" action="{{ route('pemasok.konfirmasi', [$c->slug, $d->id]) }}" class="erp-isi pub-bentuk dua">@csrf<label><span class="erp-label">Tanggal kirim</span><input type="date" class="erp-input" name="janji" required min="{{ now()->format('Y-m-d') }}" value="{{ old('janji', $janji) }}"></label><label><span class="erp-label">Catatan (opsional)</span><input class="erp-input" name="catatan" maxlength="500"></label><div class="penuh"><button class="erp-tombol {{ $janji ? '' : 'utama' }}">{{ $janji ? 'Ubah tanggal' : 'Konfirmasi' }}</button></div></form></section>
@endif
<section class="erp-bidang"><div class="erp-kepala"><h2>Kirim faktur</h2></div>
@foreach ($kiriman as $v)<p class="erp-isi">{{ $v->number }}, {{ Rp::f($v->amount) }}: {{ ['menunggu' => 'sedang diperiksa', 'diterima' => 'diproses', 'ditolak' => 'ditolak'][$v->status] }}{{ $v->reason ? ', '.$v->reason : '' }}</p>@endforeach
<form method="post" enctype="multipart/form-data" action="{{ route('pemasok.faktur', [$c->slug, $d->id]) }}" class="erp-isi pub-bentuk dua">@csrf
<label><span class="erp-label">Nomor faktur</span><input class="erp-input" name="number" required maxlength="100" value="{{ old('number') }}"></label>
<label><span class="erp-label">Tanggal faktur</span><input type="date" class="erp-input" name="date" required max="{{ now()->format('Y-m-d') }}" value="{{ old('date') }}"></label>
<label><span class="erp-label">Jumlah termasuk pajak (Rp)</span><input type="number" step="any" min="1" class="erp-input" name="amount" required value="{{ old('amount') }}"></label>
<label><span class="erp-label">Nomor faktur pajak (opsional)</span><input class="erp-input" name="tax_number" maxlength="30" value="{{ old('tax_number') }}"></label>
<label class="penuh"><span class="erp-label">Berkas faktur (PDF atau foto, maks 10 MB)</span><input type="file" class="erp-input" name="berkas" accept=".pdf,.jpg,.jpeg,.png" required></label>
<div class="penuh"><button class="erp-tombol utama">Kirim faktur</button></div></form></section>
@endsection
