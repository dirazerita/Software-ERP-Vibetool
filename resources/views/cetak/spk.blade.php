@extends('cetak.dasar')
@php
    use App\Support\Rp;
@endphp
@section('judul', 'Surat perintah kerja')
@section('nomor')<b>{{ $o->number }}</b><br>{{ $o->planned_start?->format('d/m/Y') }} s/d {{ $o->planned_end?->format('d/m/Y') }}@endsection
@section('isi')
<p>Buat <b>{{ Rp::n($o->qty, 4) }} {{ $o->product?->unit?->name }} {{ $o->product?->name }}</b> ({{ $o->product?->sku }}){{ $o->lot_number ? ', lot '.$o->lot_number : '' }}</p>
<h3>Bahan</h3><table class="isi"><thead><tr><th>SKU</th><th>Bahan</th><th class="r">Perlu</th><th>Satuan</th><th style="width:70px">Diambil</th></tr></thead><tbody>@foreach ($o->productionMaterials as $m)<tr><td>{{ $m->product?->sku }}</td><td>{{ $m->product?->name }}</td><td class="r">{{ Rp::n($m->qty_required, 4) }}</td><td>{{ $m->product?->unit?->name }}</td><td></td></tr>@endforeach</tbody></table>
<h3>Tahap</h3><table class="isi"><thead><tr><th>No</th><th>Tahap</th><th>Pusat kerja</th><th class="r">Menit</th><th>Mulai</th><th>Selesai</th><th>Baik</th><th>Gagal</th></tr></thead><tbody>@foreach ($o->productionOperations->sortBy('sequence') as $p)<tr><td>{{ $p->sequence }}</td><td>{{ $p->name }}</td><td>{{ $p->workCenter?->name }}</td><td class="r">{{ Rp::n($p->planned_minutes, 0) }}</td><td></td><td></td><td></td><td></td></tr>@endforeach</tbody></table>
<p>{{ $o->notes }}</p><table class="ttd"><tr>@foreach (['Perencana', 'Kepala produksi', 'Pelaksana'] as $n)<td>{{ $n }}<div class="ruang"></div>(.............................)</td>@endforeach</tr></table>
@endsection
