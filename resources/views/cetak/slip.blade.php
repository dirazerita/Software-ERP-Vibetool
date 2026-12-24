@extends('cetak.dasar')
@php
    use App\Support\Rp;
@endphp
@section('judul', 'Slip gaji')
@section('nomor')<b>{{ $slips[0]->payrollRun->name }}</b><br>Periode {{ $slips[0]->payrollRun->period }}@endsection
@section('isi')
@foreach ($slips as $s)
@php
    $d = $s->details ?? [];
    $b = $d['bpjs'] ?? [];
    $potong = array_filter(['Tidak masuk ('.($d['hari_potong'] ?? 0).' hari)' => $s->absence_deduction, 'BPJS JHT' => $b['jht_karyawan'] ?? 0, 'BPJS JP' => $b['jp_karyawan'] ?? 0, 'BPJS Kesehatan' => $b['kesehatan_karyawan'] ?? 0, 'PPh 21 ('.($d['metode_pajak'] ?? 'TER').')' => $s->pph21, 'Angsuran pinjaman' => $s->loan_deduction] + ($d['potongan'] ?? []));
@endphp
<table class="info"><tr><td style="width:50%"><span class="redup">Nama</span> <b>{{ $s->employee?->name }}</b><br><span class="redup">Kode</span> {{ $s->employee?->code }}</td><td><span class="redup">Jabatan</span> {{ $s->employee?->position?->name }}<br><span class="redup">Bagian</span> {{ $s->employee?->department?->name }} · PTKP {{ $s->employee?->ptkp }}</td></tr></table><br>
<table><tr><td style="width:50%;vertical-align:top;padding-right:10px"><table class="isi"><thead><tr><th>Pendapatan</th><th class="r">Rp</th></tr></thead><tbody>@foreach ($d['pendapatan'] ?? [] as $k => $v)@if ($v)<tr><td>{{ $k }}</td><td class="r">{{ Rp::n($v) }}</td></tr>@endif @endforeach</tbody></table></td>
<td style="vertical-align:top"><table class="isi"><thead><tr><th>Potongan</th><th class="r">Rp</th></tr></thead><tbody>@foreach ($potong as $k => $v)<tr><td>{{ $k }}</td><td class="r">{{ Rp::n($v) }}</td></tr>@endforeach</tbody></table></td></tr></table>
<table class="total" style="margin-top:10px"><tr class="besar"><td>Diterima</td><td class="r">{{ Rp::f($s->net) }}</td></tr></table><p><i>{{ ucfirst(Rp::terbilang($s->net)) }} rupiah</i></p>
@if ($s->bpjs_employer)<p class="redup">Iuran yang dibayar perusahaan: {{ Rp::f($s->bpjs_employer) }}</p>@endif
<table class="ttd"><tr><td>Penerima<div class="ruang"></div>{{ $s->employee?->name }}</td><td></td><td>Bagian SDM<div class="ruang"></div>(.............................)</td></tr></table>
@if (! $loop->last)<div style="page-break-after:always"></div>@endif
@endforeach
@endsection
