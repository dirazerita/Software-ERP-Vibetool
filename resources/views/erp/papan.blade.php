<x-filament-panels::page>
    @isset($proyeks)
        <label class="max-w-sm"><span class="erp-label">Proyek</span><select class="erp-input" wire:model.live="proyek"><option value="">Semua proyek</option>@foreach ($proyeks as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
    @endisset
    <div class="erp-papan" x-data="{ id: null, tuju: null }">
        @foreach ($kolom as $k)
            <section class="erp-lajur" wire:key="k{{ $k['id'] }}" :class="tuju === '{{ $k['id'] }}' && 'tuju'" x-on:dragover.prevent="tuju = '{{ $k['id'] }}'" x-on:drop.prevent="id && $wire.move(id, '{{ $k['id'] }}'); id = null; tuju = null" aria-label="{{ $k['nama'] }}">
                <header><strong>{{ $k['nama'] }} <span class="erp-redup">{{ count($k['kartu']) }}</span></strong><span class="erp-redup">{{ $k['info'] }}</span></header>
                @foreach ($k['kartu'] as $c)
                    <article class="erp-kartu" draggable="true" wire:key="c{{ $c['id'] }}" :class="id === {{ $c['id'] }} && 'seret'" x-on:dragstart="id = {{ $c['id'] }}" x-on:dragend="id = null; tuju = null">
                        @if ($c['url'])<a class="font-semibold hover:underline" href="{{ $c['url'] }}">{{ $c['judul'] }}</a>@else<strong>{{ $c['judul'] }}</strong>@endif
                        @if ($c['sub'])<p class="erp-redup">{{ $c['sub'] }}</p>@endif
                        <div class="mt-1.5 flex items-center justify-between gap-2"><span>{{ $c['kiri'] }}</span>@if ($c['kanan'])<span class="erp-lencana {{ $c['telat'] ? 'buruk' : '' }}">{{ $c['kanan'] }}</span>@endif</div>
                        <select class="erp-input mt-2 !min-h-8 !py-0.5 !text-xs" aria-label="Pindahkan {{ $c['judul'] }}" x-on:change="$wire.move({{ $c['id'] }}, $event.target.value)">@foreach ($kolom as $o)<option value="{{ $o['id'] }}" @selected($o['id'] === $k['id'])>{{ $o['nama'] }}</option>@endforeach</select>
                    </article>
                @endforeach
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
