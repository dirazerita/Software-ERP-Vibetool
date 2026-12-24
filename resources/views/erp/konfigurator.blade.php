@php
    use App\Support\Rp;
    use App\Services\ConfiguratorService as K;
@endphp
<x-filament-panels::page>
    @if (! $c)
        <p class="erp-bidang erp-kosong">Belum ada barang yang bisa dirancang. <a class="erp-tautan" href="{{ \App\Filament\Resources\Penjualan\ConfiguratorResource::getUrl() }}">Buat aturannya</a></p>
    @else
        <div class="erp-kasir">
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>{{ $c->name }}</h2>@if ($daftar->count() > 1)<select class="erp-input !w-56" aria-label="Barang" wire:model.live="barang">@foreach ($daftar as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>@endif</div>
                <div class="erp-isi space-y-5">
                    @if ($c->description)<p class="erp-redup text-sm">{{ $c->description }}</p>@endif
                    @foreach ($c->questions ?? [] as $q)
                        <div wire:key="q{{ $c->id }}{{ $q['kode'] }}">
                            @if ($q['jenis'] === 'angka')
                                <label class="block max-w-xs"><span class="erp-label">{{ $q['tanya'] }}</span><input class="erp-input" type="number" step="any" @if (is_numeric($q['min'] ?? null)) min="{{ $q['min'] }}" @endif wire:model.live.debounce.400ms="jawab.{{ $q['kode'] }}"></label>
                            @elseif ($q['jenis'] === 'ya')
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="jawab.{{ $q['kode'] }}"> <span>{{ $q['tanya'] }}</span> @if ($h = (float) (K::choices($c, $q['kode'])[0]['harga'] ?? 0))<span class="erp-redup">{{ $h > 0 ? '+' : '' }}{{ Rp::f($h) }}</span>@endif</label>
                            @else
                                <fieldset><legend class="erp-label">{{ $q['tanya'] }}</legend><div class="flex flex-wrap gap-2">@foreach (K::choices($c, $q['kode']) as $o)<label class="erp-tombol cursor-pointer"><input type="radio" name="{{ $q['kode'] }}" value="{{ $o['nama'] }}" wire:model.live="jawab.{{ $q['kode'] }}"> <span>{{ $o['nama'] }}</span> @if ((float) ($o['harga'] ?? 0))<span class="erp-redup">{{ $o['harga'] > 0 ? '+' : '' }}{{ Rp::n($o['harga']) }}</span>@endif</label>@endforeach</div></fieldset>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Hasil</h2></div>
                <div class="erp-isi space-y-4 text-sm">
                    @if ($hasil['galat'])
                        <ul class="erp-buruk space-y-1">@foreach ($hasil['galat'] as $g)<li>{{ $g }}</li>@endforeach</ul>
                    @endif
                    <div class="erp-total besar"><span>Harga satuan</span><span>{{ Rp::f($hasil['harga']) }}</span></div>
                    @if ($biaya && $hasil['biaya'])<div class="erp-total"><span class="erp-redup">Biaya bahan dan proses</span><span>{{ Rp::f($hasil['biaya']) }}</span></div><div class="erp-total"><span class="erp-redup">Perkiraan laba</span><span class="{{ $hasil['harga'] < $hasil['biaya'] ? 'erp-buruk' : 'erp-baik' }}">{{ $hasil['harga'] > 0 ? Rp::n(($hasil['harga'] - $hasil['biaya']) / $hasil['harga'] * 100, 1) : 0 }}%</span></div>@endif
                    @if ($hasil['bahan'])
                        <table class="erp-tabel"><thead><tr><th>Bahan</th><th class="kanan">Jumlah</th></tr></thead><tbody>@foreach ($hasil['bahan'] as $b)<tr><td>{{ $b['nama'] }}</td><td class="kanan">{{ Rp::n($b['qty'], 3) }}</td></tr>@endforeach</tbody></table>
                    @endif
                    @if ($hasil['proses'])
                        <table class="erp-tabel"><thead><tr><th>Proses</th><th class="kanan">Menit</th></tr></thead><tbody>@foreach ($hasil['proses'] as $b)<tr><td>{{ $b['nama'] }}</td><td class="kanan">{{ Rp::n($b['menit'], 1) }}</td></tr>@endforeach</tbody></table>
                    @endif
                    <label class="block"><span class="erp-label">Jumlah barang</span><input class="erp-input" type="number" min="1" step="any" wire:model="jumlah"></label>
                    <label class="block"><span class="erp-label">Pelanggan</span><select class="erp-input" wire:model="pelanggan"><option value="">Pilih pelanggan</option>@foreach ($mitra as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                    <div class="flex flex-wrap gap-2"><button type="button" class="erp-tombol utama" wire:click="tawarkan" wire:loading.attr="disabled" @disabled($hasil['galat'])>Buat penawaran</button><button type="button" class="erp-tombol" wire:click="simpan" wire:loading.attr="disabled" @disabled($hasil['galat'])>Simpan hasil</button></div>
                </div>
            </section>
        </div>
    @endif
</x-filament-panels::page>
