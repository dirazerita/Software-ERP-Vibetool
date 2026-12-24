<x-filament-panels::page>
    @if (! $aplikasi)
        <div class="erp-pilihan-kisi">
            @forelse ($daftar as [$m, $n])
                <a class="erp-bidang erp-isi block" href="{{ \App\Filament\Pages\Studio\Aplikasi::getUrl(['m' => $m->slug]) }}"><span class="flex items-center gap-2"><x-filament::icon :icon="$m->icon" class="h-5 w-5" /><b>{{ $m->name }}</b></span><p class="erp-redup erp-kecil">{{ $m->description }}</p><p class="erp-kecil">{{ $n }} data</p></a>
            @empty
                <p class="erp-kosong">Belum ada aplikasi. Buat formulir, daftar, dan alur kerja sendiri tanpa kode.</p>
            @endforelse
        </div>
    @else
        <div class="flex flex-wrap items-end gap-2">
            @foreach (['daftar' => 'Daftar'] + ($aplikasi->statuses ? ['papan' => 'Papan'] : []) + ['ringkasan' => 'Ringkasan'] as $k => $l)<button type="button" class="erp-tombol {{ $lihat === $k ? 'utama' : '' }}" wire:click="$set('tampil', '{{ $k }}')">{{ $l }}</button>@endforeach
            @if ($lihat === 'ringkasan')
                <label class="erp-kecil">Kelompokkan menurut<select class="erp-input" wire:model.live="kelompok">@foreach ($pilihan as $k => $l)<option value="{{ $k }}" @selected($k === $g)>{{ $l }}</option>@endforeach</select></label>
                @if ($angka)<label class="erp-kecil">Yang dihitung<select class="erp-input" wire:model.live="nilai"><option value="">Banyak data</option>@foreach ($angka as $k => $l)<option value="{{ $k }}" @selected($k === $n)>{{ $l }}</option>@endforeach</select></label>@endif
            @endif
        </div>
        @if ($lihat === 'daftar')
            {{ $this->table }}
        @elseif ($lihat === 'papan')
            <div class="erp-papan" x-data="{ id: null, tuju: null }">
                @foreach ($kolom as $i => $k)
                    <section class="erp-lajur" wire:key="k{{ $i }}" data-tahap="{{ $k['nama'] }}" :class="tuju === {{ $i }} && 'tuju'" x-on:dragover.prevent="tuju = {{ $i }}" x-on:drop.prevent="id && $wire.move(id, $el.dataset.tahap); id = null; tuju = null" aria-label="{{ $k['nama'] }}">
                        <header><strong>{{ $k['nama'] }} <span class="erp-redup">{{ count($k['kartu']) }}</span></strong></header>
                        @foreach ($k['kartu'] as $r)
                            <article class="erp-kartu" draggable="true" wire:key="r{{ $r->id }}" :class="id === {{ $r->id }} && 'seret'" x-on:dragstart="id = {{ $r->id }}" x-on:dragend="id = null; tuju = null">
                                <strong>{{ $r->title ?: $r->number }}</strong><p class="erp-redup">{{ $r->number }}</p>
                                @foreach ($kecil as $f)@if (($v = \App\Services\StudioService::show($f, $r->data[$f['key']] ?? null)) !== '' && $v !== $r->title)<p class="erp-kecil"><span class="erp-redup">{{ $f['label'] }}</span> {{ $v }}</p>@endif @endforeach
                                <select class="erp-input mt-2 !min-h-8 !py-0.5 !text-xs" aria-label="Pindahkan {{ $r->number }}" x-on:change="$wire.move({{ $r->id }}, $event.target.value)">@foreach ($kolom as $o)<option @selected($o['nama'] === $k['nama'])>{{ $o['nama'] }}</option>@endforeach</select>
                            </article>
                        @endforeach
                    </section>
                @endforeach
            </div>
        @else
            @php($maks = max([1, ...array_map(fn ($b) => abs($n ? $b['nilai'] : $b['jumlah']), $baris)]))
            <div class="erp-bidang overflow-x-auto"><table class="erp-tabel"><thead><tr><th>{{ $pilihan[$g] }}</th><th class="angka">Banyak data</th>@if ($n)<th class="angka">{{ $angka[$n] }}</th>@endif<th class="w-1/3"><span class="sr-only">Perbandingan</span></th></tr></thead><tbody>
                @forelse ($baris as $b)<tr><td>{{ preg_match('/^(\d{4})-(\d\d)$/', $b['nama'], $x) ? $x[2].'/'.$x[1] : $b['nama'] }}</td><td class="angka">{{ $b['jumlah'] }}</td>@if ($n)<td class="angka">{{ $uang ? \App\Support\Rp::f($b['nilai']) : \App\Support\Rp::n($b['nilai']) }}</td>@endif<td><div class="erp-batang"><span style="width:{{ round(abs($n ? $b['nilai'] : $b['jumlah']) / $maks * 100, 1) }}%"></span></div></td></tr>
                @empty<tr><td colspan="4" class="erp-kosong">Belum ada data.</td></tr>@endforelse
            </tbody></table></div>
        @endif
    @endif
</x-filament-panels::page>
