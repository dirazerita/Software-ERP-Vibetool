@extends('publik.dasar')
@php
    use App\Support\Rp;
    $buka = $faktur->where('status', 'terbuka');
@endphp
@section('judul', 'Portal pelanggan')
@section('isi')
<div><h1>Halo, {{ $p->name }}</h1><p class="erp-redup">{{ $buka->count() ? $buka->count().' tagihan belum lunas, sisa '.Rp::f($buka->sum(fn ($d) => ($d->total - $d->paid) * $d->rate)) : 'Semua tagihan sudah lunas.' }}@if ($p->points) Poin Anda {{ Rp::n($p->points) }}.@endif</p></div>
@foreach (['Tagihan' => $faktur, 'Pesanan dan penawaran' => $pesanan] as $judul => $rows)
<section class="erp-bidang"><div class="erp-kepala"><h2>{{ $judul }}</h2></div><div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Nomor</th><th>Tanggal</th><th>Status</th><th class="kanan">Total</th>@if ($judul === 'Tagihan')<th class="kanan">Sisa</th>@endif</tr></thead><tbody>@forelse ($rows as $d)<tr><td><a href="{{ route('dokumen.publik', $d->token) }}">{{ $d->number }}</a></td><td>{{ $d->date->format('d/m/Y') }}</td><td><span class="erp-lencana {{ $d->status === 'selesai' ? 'baik' : ($judul === 'Tagihan' && $d->due_date && $d->due_date < now()->startOfDay() ? 'buruk' : '') }}">{{ $judul === 'Tagihan' ? ($d->status === 'selesai' ? 'Lunas' : 'Tempo '.$d->due_date?->format('d/m/Y')) : config('erp.statuses')[$d->status] }}</span></td><td class="kanan">{{ Rp::f($d->total, $d->currency) }}</td>@if ($judul === 'Tagihan')<td class="kanan">{{ $d->status === 'terbuka' ? Rp::f($d->total - $d->paid, $d->currency) : '' }}</td>@endif</tr>@empty<tr><td colspan="5"><p class="erp-kosong">Belum ada.</p></td></tr>@endforelse</tbody></table></div></section>
@endforeach
<section class="erp-bidang"><div class="erp-kepala"><h2>Tiket bantuan</h2></div>@if ($tiket->isNotEmpty())<div class="erp-gulung"><table class="erp-tabel"><tbody>@foreach ($tiket as $t)<tr><td><a href="{{ route('tiket.lihat', $t->token) }}">{{ $t->number }}</a></td><td>{{ $t->subject }}</td><td><span class="erp-lencana {{ $t->resolved_at ? 'baik' : 'awas' }}">{{ ucfirst($t->status) }}</span></td></tr>@endforeach</tbody></table></div>@endif
<form method="post" class="erp-isi pub-bentuk">@csrf<label><span class="erp-label">Judul</span><input class="erp-input" name="subject" required maxlength="200" value="{{ old('subject') }}"></label><label><span class="erp-label">Penjelasan</span><textarea class="erp-input" name="description" rows="3" required>{{ old('description') }}</textarea></label><div><button class="erp-tombol utama">Kirim tiket</button></div></form></section>
@endsection
