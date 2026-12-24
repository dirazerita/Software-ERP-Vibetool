@php
    use App\Support\Rp;
    $stok = \App\Models\StockBalance::with('warehouse', 'location', 'lot')->where('product_id', $r->id)->where('qty', '!=', 0)->get();
    $gerak = \App\Models\StockMove::with('warehouse')->where('product_id', $r->id)->latest('id')->limit(15)->get();
@endphp
@if ($r->type === 'stok')
<section class="erp-bidang erp-angka overflow-hidden">@foreach (['Stok' => Rp::n($r->qty_on_hand).' '.$r->unit?->name, 'Dipesan pelanggan' => Rp::n(\App\Services\StockService::reserved($r->id)), 'Akan datang' => Rp::n(\App\Services\StockService::incoming($r->id)), 'Nilai stok' => Rp::short($r->stock_value), 'Harga pokok' => Rp::f($r->cost)] as $l => $v)<div><small>{{ $l }}</small><b>{{ $v }}</b></div>@endforeach</section>
<div class="grid gap-4 xl:grid-cols-2">
    <section class="erp-bidang"><div class="erp-kepala"><h2>Stok per gudang</h2></div><div class="erp-gulung"><table class="erp-tabel"><tbody>@forelse ($stok as $s)<tr><td>{{ $s->warehouse?->name }}</td><td>{{ $s->location?->code }}</td><td>{{ $s->lot?->number }}{{ $s->lot?->expired_at ? ' (exp '.$s->lot->expired_at->format('d/m/Y').')' : '' }}</td><td class="kanan">{{ Rp::n($s->qty, 4) }}</td></tr>@empty<tr><td><p class="erp-kosong">Stok kosong.</p></td></tr>@endforelse</tbody></table></div></section>
    <section class="erp-bidang"><div class="erp-kepala"><h2>Pergerakan terakhir</h2></div><div class="erp-gulung"><table class="erp-tabel"><tbody>@forelse ($gerak as $g)<tr><td>{{ $g->date->format('d/m/Y') }}</td><td>{{ $g->description ?: ucfirst(str_replace('_', ' ', $g->kind)) }}</td><td>{{ $g->warehouse?->name }}</td><td class="kanan {{ $g->qty < 0 ? 'erp-buruk' : 'erp-baik' }}">{{ $g->qty > 0 ? '+' : '' }}{{ Rp::n($g->qty, 4) }}</td></tr>@empty<tr><td><p class="erp-kosong">Belum ada pergerakan.</p></td></tr>@endforelse</tbody></table></div></section>
</div>
@endif
