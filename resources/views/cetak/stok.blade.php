@extends('cetak.dasar')
@php
    use App\Support\Rp;
    $opname = $e->type === 'opname';
@endphp
@section('judul', ['transfer' => 'Transfer stok', 'masuk' => 'Penyesuaian masuk', 'keluar' => 'Penyesuaian keluar', 'opname' => 'Stok opname'][$e->type] ?? 'Mutasi stok')
@section('nomor')<b>{{ $e->number }}</b><br>{{ $e->date->format('d/m/Y') }}@endsection
@section('isi')
<p>Gudang: <b>{{ $e->warehouse?->name }}</b>@if ($e->toWarehouse) ke <b>{{ $e->toWarehouse->name }}</b>@endif {{ $e->reason ? '· '.$e->reason : '' }}</p>
<table class="isi"><thead><tr><th>SKU</th><th>Barang</th><th>Lot/seri</th>@if ($opname)<th class="r">Catatan sistem</th><th class="r">Hitungan</th><th class="r">Selisih</th>@else<th class="r">Jumlah</th>@endif<th>Satuan</th></tr></thead><tbody>@foreach ($e->lines as $l)<tr><td>{{ $l->product?->sku }}</td><td>{{ $l->product?->name }}</td><td>{{ $l->lot_number }}</td>@if ($opname)<td class="r">{{ Rp::n($l->system_qty, 4) }}</td>@endif<td class="r">{{ Rp::n($l->qty, 4) }}</td>@if ($opname)<td class="r">{{ Rp::n($l->qty - $l->system_qty, 4) }}</td>@endif<td>{{ $l->product?->unit?->name }}</td></tr>@endforeach</tbody></table>
<p>{{ $e->notes }}</p><table class="ttd"><tr>@foreach (['Dibuat', 'Diperiksa', 'Diterima'] as $n)<td>{{ $n }}<div class="ruang"></div>(.............................)</td>@endforeach</tr></table>
@endsection
