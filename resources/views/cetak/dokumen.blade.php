@extends('cetak.dasar')
@php
    use App\Services\DocumentService;
    use App\Support\Rp;
    $harga = ! in_array($doc->type, ['pengiriman', 'permintaan_beli', 'rfq'], true);
    $jual = DocumentService::config($doc->type)['side'] === 'jual';
@endphp
@section('judul', DocumentService::label($doc->type).($doc->is_dp ? ' uang muka' : ''))
@section('nomor')<b>{{ $doc->number }}</b><br>{{ $doc->date->format('d/m/Y') }}@if ($doc->status === 'draft')<br><b style="color:#b45309">DRAF</b>@elseif ($doc->status === 'batal')<br><b style="color:#be123c">BATAL</b>@endif @endsection
@section('isi')
<table class="info"><tr><td style="width:50%">@if ($doc->partner)<span class="redup">{{ $jual ? 'Kepada' : 'Pemasok' }}</span><br><b>{{ $doc->partner->name }}</b><br>{{ $doc->ship_address ?: $doc->partner->address }}<br>{{ $doc->partner->phone }}@if ($doc->partner->npwp)<br>NPWP {{ $doc->partner->npwp }}@endif @endif</td>
<td>@foreach (array_filter([$doc->type === 'penawaran' ? 'Berlaku sampai' : (str_starts_with($doc->type, 'faktur') ? 'Jatuh tempo' : 'Dibutuhkan') => $doc->due_date?->format('d/m/Y'), 'Referensi' => $doc->reference, 'Sales' => $doc->salesperson?->name, 'Gudang' => $harga ? null : $doc->warehouse?->name, 'Nomor faktur pajak' => $doc->tax_number]) as $l => $v)<span class="redup">{{ $l }}:</span> {{ $v }}<br>@endforeach</td></tr></table><br>
<table class="isi"><thead><tr><th style="width:18px">No</th><th>Barang/jasa</th><th class="r">Jumlah</th><th>Satuan</th>@if ($harga)<th class="r">Harga</th><th class="r">Disk</th><th class="r">Jumlah harga</th>@else<th>Lot/keterangan</th>@endif</tr></thead><tbody>
@foreach ($doc->lines as $i => $l)<tr><td>{{ $i + 1 }}</td><td>{{ $l->description }}@if ($l->product)<br><span class="redup">{{ $l->product->sku }}</span>@endif</td><td class="r">{{ Rp::n($l->qty, 4) }}</td><td>{{ $l->unit?->name }}</td>@if ($harga)<td class="r">{{ Rp::n($l->price) }}</td><td class="r">{{ $l->discount ? Rp::n($l->discount).'%' : '' }}</td><td class="r">{{ Rp::n($l->subtotal) }}</td>@else<td>{{ $l->lot_number }}</td>@endif</tr>@endforeach
</tbody></table><br>
@if ($harga)
<table><tr><td style="width:52%;vertical-align:top;padding-right:16px">@if ($doc->type === 'faktur_jual')<span class="redup">Terbilang</span><br><i>{{ ucfirst(Rp::terbilang($doc->total)) }} {{ $doc->currency === 'IDR' ? 'rupiah' : $doc->currency }}</i><br><br>@endif @if ($doc->notes)<span class="redup">Catatan</span><br>{!! nl2br(e($doc->notes)) !!}<br><br>@endif @if ($doc->terms)<span class="redup">Syarat dan ketentuan</span><br>{!! nl2br(e($doc->terms)) !!}@endif</td><td>
<table class="total">@foreach (['Subtotal' => $doc->subtotal, 'Potongan' => -$doc->discount_total, 'Uang muka' => -$doc->dp_applied, 'Dasar pengenaan pajak' => $doc->tax_total ? $doc->dpp : 0, 'Pajak' => $doc->tax_total, 'Ongkos kirim' => $doc->shipping] as $l => $v)@if ($l === 'Subtotal' || abs($v) > 0.004)<tr><td class="redup">{{ $l }}</td><td class="r">{{ Rp::f($v, $doc->currency) }}</td></tr>@endif @endforeach
<tr class="besar"><td>Total</td><td class="r">{{ Rp::f($doc->total, $doc->currency) }}</td></tr>@if ($doc->paid > 0)<tr><td class="redup">Sudah dibayar</td><td class="r">{{ Rp::f($doc->paid, $doc->currency) }}</td></tr><tr><td><b>Sisa</b></td><td class="r"><b>{{ Rp::f($doc->total - $doc->paid, $doc->currency) }}</b></td></tr>@endif</table></td></tr></table>
@else{!! nl2br(e($doc->notes)) !!}@endif
<table class="ttd"><tr>@foreach ($doc->type === 'pengiriman' ? ['Disiapkan', 'Pengirim', 'Penerima'] : ($jual ? ['', '', 'Hormat kami'] : ['Diminta', 'Disetujui', 'Pemasok']) as $n)<td>{{ $n }}<div class="ruang"></div>{{ $n ? '(.............................)' : '' }}</td>@endforeach</tr></table>
@endsection
