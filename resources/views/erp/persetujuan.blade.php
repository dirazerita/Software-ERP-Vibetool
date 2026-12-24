<x-filament-panels::page>
    <div class="space-y-3">
        @forelse ($tunggu as $a)
            @php($d = \App\Filament\Pages\Persetujuan::describe($a->approvable))
            <article class="erp-bidang erp-isi grid gap-3 lg:grid-cols-[1fr_22rem] lg:items-end" wire:key="a{{ $a->id }}">
                <div>
                    <p class="erp-redup erp-kecil">{{ $d['jenis'] }} · tingkat {{ $a->level }} · {{ $a->created_at->diffForHumans() }}</p>
                    <h2 class="mt-0.5 font-semibold">@if ($d['url'])<a class="erp-tautan" href="{{ $d['url'] }}">{{ $d['judul'] }}</a>@else{{ $d['judul'] }}@endif @if ($d['nilai'])<span class="ml-2">{{ $d['nilai'] }}</span>@endif</h2>
                    <p class="text-sm">{{ $d['ket'] }}</p>
                </div>
                <div class="flex gap-2">
                    <input class="erp-input" wire:model="catatan.{{ $a->id }}" placeholder="Catatan (opsional)" aria-label="Catatan" maxlength="500">
                    <button type="button" class="erp-tombol bahaya" wire:click="putuskan({{ $a->id }}, false)">Tolak</button>
                    <button type="button" class="erp-tombol utama" wire:click="putuskan({{ $a->id }}, true)">Setujui</button>
                </div>
            </article>
        @empty
            <div class="erp-bidang erp-kosong">Tidak ada yang menunggu persetujuan Anda.</div>
        @endforelse
        @if ($riwayat->isNotEmpty())
            <section class="erp-bidang">
                <div class="erp-kepala"><h2>Keputusan terakhir Anda</h2></div>
                <div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Waktu</th><th>Jenis</th><th>Data</th><th>Keputusan</th><th>Catatan</th></tr></thead><tbody>
                    @foreach ($riwayat as $a) @php($d = \App\Filament\Pages\Persetujuan::describe($a->approvable))
                        <tr><td>{{ $a->decided_at?->format('d/m/Y H:i') }}</td><td>{{ $d['jenis'] }}</td><td>{{ $d['judul'] }}</td><td><span class="erp-lencana {{ $a->status === 'disetujui' ? 'baik' : 'buruk' }}">{{ ucfirst($a->status) }}</span></td><td>{{ $a->note }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
