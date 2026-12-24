<x-filament-panels::page>
    <div class="erp-obrolan erp-bidang {{ $aktif ? 'terbuka' : '' }}" wire:poll.5s.visible>
        <aside>
            @forelse ($daftar as $r)
                <button type="button" wire:key="r{{ $r->id }}" wire:click="buka({{ $r->id }})" class="{{ $aktif?->id === $r->id ? 'aktif' : '' }}">
                    <span class="erp-inisial" aria-hidden="true">{{ mb_strtoupper(mb_substr($r->judul, 0, 1)) }}</span>
                    <span class="min-w-0 flex-1"><b class="block truncate">{{ $r->judul }}</b><small class="block truncate erp-redup">{{ $r->akhir ? ($r->akhir->removed_at ? 'Pesan dihapus' : ($r->akhir->body ?: $r->akhir->file_name)) : 'Belum ada pesan' }}</small></span>
                    <span class="text-right"><small class="erp-redup block">{{ $r->last_at?->isToday() ? $r->last_at->format('H:i') : $r->last_at?->format('d/m') }}</small>@if ($r->baru)<span class="erp-hitung" aria-label="{{ $r->baru }} pesan baru">{{ $r->baru }}</span>@endif</span>
                </button>
            @empty
                <p class="erp-kosong">Belum ada obrolan. Mulai dengan tombol Obrolan baru.</p>
            @endforelse
        </aside>
        <section>
            @if ($aktif)
                <header><button type="button" class="erp-tombol lg:!hidden" wire:click="tutup" aria-label="Kembali ke daftar">&larr;</button><div class="min-w-0 flex-1"><h2 class="truncate font-semibold">{{ $aktif->judul }}</h2>@if ($aktif->kind === 'grup')<p class="erp-redup erp-kecil truncate">{{ $aktif->members->map(fn ($m) => $m->user?->name)->filter()->implode(', ') }}</p>@endif</div><input class="erp-input !w-40" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari pesan" aria-label="Cari pesan"></header>
                <div class="erp-pesan" x-data="{ bawah() { this.$el.scrollTop = this.$el.scrollHeight } }" x-init="bawah(); let n = $el.children.length; new MutationObserver(() => { if ($el.children.length !== n) { n = $el.children.length; bawah(); } }).observe($el, { childList: true })" wire:key="isi{{ $aktif->id }}" role="log" aria-live="polite">
                    @if ($isi->count() >= $tampil)<button type="button" class="erp-tautan mx-auto text-sm" wire:click="$set('tampil', {{ $tampil + 50 }})">Tampilkan pesan lama</button>@endif
                    @forelse ($isi as $m)
                        @php($saya = (int) $m->user_id === (int) auth()->id())
                        <article wire:key="m{{ $m->id }}" class="{{ $saya ? 'saya' : '' }}">
                            @if (! $saya && $aktif->kind === 'grup')<b class="erp-kecil">{{ $m->user?->name }}</b>@endif
                            @if ($m->removed_at)<i class="erp-redup">Pesan dihapus</i>
                            @else
                                @if ($m->file)
                                    @if (preg_match('/\.(png|jpe?g|webp|gif)$/i', $m->file))<a href="{{ route('berkas.obrolan', $m->id) }}" target="_blank"><img src="{{ route('berkas.obrolan', $m->id) }}" alt="{{ $m->file_name }}" loading="lazy"></a>
                                    @else<a class="erp-tautan" href="{{ route('berkas.obrolan', $m->id) }}" target="_blank">{{ $m->file_name }}</a>@endif
                                @endif
                                @if ($m->body)<p>{{ $m->body }}</p>@endif
                            @endif
                            <footer>{{ $m->created_at->isToday() ? $m->created_at->format('H:i') : $m->created_at->format('d/m H:i') }}@if ($saya && ! $m->removed_at)<button type="button" wire:click="hapus({{ $m->id }})" wire:confirm="Hapus pesan ini untuk semua orang?">Hapus</button>@endif</footer>
                        </article>
                    @empty<p class="erp-kosong">{{ $cari !== '' ? 'Tidak ada pesan yang cocok.' : 'Tulis pesan pertama.' }}</p>@endforelse
                </div>
                <form wire:submit="kirim">
                    <label class="erp-tombol cursor-pointer" title="Lampirkan berkas"><x-filament::icon icon="heroicon-m-paper-clip" class="h-5 w-5" /><span class="sr-only">Lampirkan berkas</span><input type="file" class="sr-only" wire:model="berkas"></label>
                    <div class="min-w-0 flex-1"><textarea class="erp-input" rows="1" wire:model="pesan" maxlength="5000" placeholder="Tulis pesan" aria-label="Pesan" x-on:keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $wire.kirim(); }"></textarea>
                        <p class="erp-kecil erp-redup" wire:loading wire:target="berkas">Mengunggah...</p>@if ($berkas)<p class="erp-kecil truncate" wire:loading.remove wire:target="berkas">{{ $berkas->getClientOriginalName() }}</p>@endif
                        @error('berkas')<p class="erp-kecil erp-buruk">{{ $message }}</p>@enderror</div>
                    <button class="erp-tombol utama" wire:loading.attr="disabled" wire:target="kirim,berkas">Kirim</button>
                </form>
            @else
                <p class="erp-kosong m-auto">Pilih obrolan di samping.</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
