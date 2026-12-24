@php
    use App\Support\Rp;
@endphp
<!doctype html><html lang="id"><head><meta charset="utf-8"><title>{{ $s['nomor'] }}</title><style>@page{margin:0}body{width:72mm;margin:0 auto;padding:4mm 3mm;font:12px/1.4 ui-monospace,Menlo,Consolas,monospace;color:#000}.t{text-align:center}.b{display:flex;justify-content:space-between;gap:8px}hr{border:0;border-top:1px dashed #000;margin:6px 0}strong{font-size:14px}a{color:#000}</style></head><body>
<div class="t"><strong>{{ $s['toko'] }}</strong><br>{{ $s['alamat'] }}<br>{{ $s['telepon'] }}</div><hr>
<div class="b"><span>{{ $s['nomor'] }}</span><span>{{ $s['waktu'] }}</span></div><div>Kasir: {{ $s['kasir'] }}<br>Pelanggan: {{ $s['pelanggan'] }}</div><hr>
@foreach ($s['baris'] as $l)<div>{{ $l['nama'] }}</div><div class="b"><span>{{ Rp::n($l['qty']) }} {{ $l['satuan'] }} x {{ Rp::n($l['harga']) }}{{ $l['disk'] ? ' -'.Rp::n($l['disk']).'%' : '' }}</span><span>{{ Rp::n($l['jumlah']) }}</span></div>@endforeach<hr>
<div class="b"><span>Subtotal</span><span>{{ Rp::n($s['subtotal']) }}</span></div>@if ($s['potongan'])<div class="b"><span>Potongan {{ implode(', ', $s['promo']) }}</span><span>-{{ Rp::n($s['potongan']) }}</span></div>@endif @if ($s['pajak'])<div class="b"><span>Pajak</span><span>{{ Rp::n($s['pajak']) }}</span></div>@endif
<div class="b"><strong>TOTAL</strong><strong>{{ Rp::f(round($s['total'])) }}</strong></div>@foreach ($s['bayar'] as $b)<div class="b"><span>{{ $b['cara'] }}</span><span>{{ Rp::n($b['jumlah']) }}</span></div>@endforeach<div class="b"><span>Kembalian</span><span>{{ Rp::n($s['kembali']) }}</span></div>@if ($s['sisa'] > 0)<div class="b"><span>Sisa bon</span><span>{{ Rp::n($s['sisa']) }}</span></div>@endif @if ($s['poin'])<div>Poin Anda: {{ $s['poin'] }}</div>@endif<hr>
<div class="t">{{ $s['pesan'] }}<br><br><small>{{ config('erp.brand.before') }}<a href="{{ config('erp.brand.url') }}">{{ config('erp.brand.link_text') }}</a></small></div></body></html>
