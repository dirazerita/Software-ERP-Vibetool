@php
    use App\Support\Rp;
    use App\Services\RestaurantService as R;
@endphp
<x-filament-panels::page>
    <div class="space-y-3" wire:poll.10s>
        <div class="flex flex-wrap items-end gap-3"><label class="block w-52"><span class="erp-label">Bagian</span><select class="erp-input" wire:model.live="bagian"><option value="">Semua bagian</option>@foreach ($bagians as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label><p class="erp-redup pb-2 text-sm">{{ $jumlah['antre'] ?? 0 }} antre, {{ $jumlah['dimasak'] ?? 0 }} dimasak, {{ $jumlah['siap'] ?? 0 }} siap diantar</p></div>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            @forelse ($pesanan as $id => $items)
                @php
                    $o = $items[0]->diningOrder;
                    $menit = (int) ($items->min('sent_at') ?? now())->diffInMinutes(now());
                @endphp
                <article class="erp-bidang" wire:key="p{{ $id }}">
                    <div class="erp-kepala"><h2>{{ $o->diningTable ? 'Meja '.$o->diningTable->code : R::KINDS[$o->kind].' '.$o->number }}</h2><span class="erp-lencana {{ $menit >= 20 ? 'buruk' : ($menit >= 10 ? 'awas' : '') }}">{{ $menit }} menit</span></div>
                    <ul>@foreach ($items as $i)<li class="flex items-start justify-between gap-2 border-b border-[var(--erp-garis)] px-4 py-2" wire:key="d{{ $i->id }}"><div><b class="font-semibold">{{ Rp::n($i->qty) }} {{ $i->name }}</b>@if ($i->note)<p class="erp-buruk text-sm font-semibold">{{ $i->note }}</p>@endif<p class="erp-redup erp-kecil">{{ R::STEPS[$i->status] }}</p></div><button type="button" class="erp-tombol {{ $i->status === 'dimasak' ? 'utama' : '' }}" wire:click="maju({{ $i->id }})">{{ ['antre' => 'Masak', 'dimasak' => 'Siap', 'siap' => 'Antar'][$i->status] }}</button></li>@endforeach</ul>
                    @if ($items->count() > 1 && $items->whereIn('status', ['antre', 'dimasak'])->isNotEmpty())<div class="p-3"><button type="button" class="erp-tombol w-full" wire:click="majuSemua({{ $id }})">Majukan semua</button></div>@endif
                </article>
            @empty
                <p class="erp-bidang erp-kosong md:col-span-2 xl:col-span-4">Tidak ada pesanan di dapur.</p>
            @endforelse
        </div>
    </div>
</x-filament-panels::page>
