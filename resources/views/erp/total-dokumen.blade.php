@php
    $s = $this->data ?? [];
    $h = \App\Erp\DocumentResource::preview($s);
    $c = $s['currency'] ?? 'IDR';
@endphp
<div class="text-sm">
    @foreach (['subtotal' => 'Subtotal', 'discount_total' => 'Potongan', 'dp_applied' => 'Uang muka dipakai', 'dpp' => 'Dasar pajak', 'tax_total' => 'Pajak'] as $k => $l)
        @if ($k === 'subtotal' || abs($h[$k]) > 0.004)<div class="erp-total"><span class="erp-redup">{{ $l }}</span><span>{{ \App\Support\Rp::f($h[$k], $c) }}</span></div>@endif
    @endforeach
    <div class="erp-total besar mt-1 border-t border-[var(--erp-garis)] pt-2"><span>Total</span><span>{{ \App\Support\Rp::f($h['total'], $c) }}</span></div>
</div>
