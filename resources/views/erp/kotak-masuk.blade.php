<x-filament-panels::page>
    <div class="flex flex-wrap gap-2">
        @foreach (['terbuka' => 'Terbuka', 'saya' => 'Tugas saya', 'selesai' => 'Selesai'] as $k => $l)<button type="button" class="erp-tombol {{ $saring === $k ? 'utama' : '' }}" wire:click="$set('saring', '{{ $k }}')">{{ $l }}</button>@endforeach
        <select class="erp-input !w-auto" wire:model.live="saluran" aria-label="Saluran"><option value="">Semua saluran</option>@foreach (\App\Services\InboxService::CHANNELS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        <input class="erp-input !w-48" type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama atau isi pesan" aria-label="Cari nama atau isi pesan">
    </div>
    <div class="erp-obrolan erp-bidang {{ $aktif ? 'terbuka' : '' }}" wire:poll.8s.visible>
        <aside>
            @forelse ($daftar as $c)
                <button type="button" wire:key="c{{ $c->id }}" wire:click="pilih({{ $c->id }})" class="{{ $aktif?->id === $c->id ? 'aktif' : '' }}">
                    <span class="erp-inisial" aria-hidden="true">{{ mb_strtoupper(mb_substr(ltrim($c->name, '+'), 0, 1)) }}</span>
                    <span class="min-w-0 flex-1"><b class="block truncate">{{ $c->name }}</b><small class="block truncate erp-redup">{{ $c->last_text }}</small><small class="erp-redup">{{ \App\Services\InboxService::CHANNELS[$c->channel] ?? $c->channel }}</small></span>
                    <span class="text-right"><small class="erp-redup block">{{ $c->last_message_at?->isToday() ? $c->last_message_at->format('H:i') : $c->last_message_at?->format('d/m') }}</small>@if ($c->unread)<span class="erp-hitung" aria-label="{{ $c->unread }} pesan baru">{{ $c->unread }}</span>@endif</span>
                </button>
            @empty
                <p class="erp-kosong">Belum ada percakapan. Sambungkan WhatsApp, email, atau obrolan situs di Pengaturan > Perusahaan > Integrasi.</p>
            @endforelse
        </aside>
        <section>
            @if ($aktif)
                <header>
                    <button type="button" class="erp-tombol lg:!hidden" wire:click="pilih(null)" aria-label="Kembali ke daftar">&larr;</button>
                    <div class="min-w-0 flex-1"><h2 class="truncate font-semibold">{{ $aktif->name }}</h2><p class="erp-redup erp-kecil truncate">{{ collect([\App\Services\InboxService::CHANNELS[$aktif->channel] ?? null, $aktif->marketplaceShop?->name, $aktif->handle, $aktif->partner?->name])->filter()->unique()->implode(' · ') }}</p></div>
                    @if ($boleh)
                        @if ($aktif->user)<span class="erp-kecil erp-redup">{{ $aktif->user->name }}</span>@else<button type="button" class="erp-tombol" wire:click="ambil">Ambil</button>@endif
                        <button type="button" class="erp-tombol" wire:click="ubahStatus">{{ $aktif->status === 'selesai' ? 'Buka lagi' : 'Tandai selesai' }}</button>
                    @endif
                </header>
                @if ($dokumen->isNotEmpty())<p class="erp-kecil px-3 py-2 flex flex-wrap gap-x-4 gap-y-1">@foreach ($dokumen as $d)<a class="erp-tautan" href="{{ \App\Erp\DocumentResource::link($d) }}">{{ $d->number }}</a><span class="erp-redup">{{ \App\Support\Rp::f($d->total) }}</span>@endforeach</p>@endif
                <div class="erp-pesan" x-data="{ bawah() { this.$el.scrollTop = this.$el.scrollHeight } }" x-init="bawah(); let n = $el.children.length; new MutationObserver(() => { if ($el.children.length !== n) { n = $el.children.length; bawah(); } }).observe($el, { childList: true })" wire:key="isi{{ $aktif->id }}" role="log" aria-live="polite">
                    @if ($isi->count() >= $tampil)<button type="button" class="erp-tautan mx-auto text-sm" wire:click="$set('tampil', {{ $tampil + 50 }})">Tampilkan pesan lama</button>@endif
                    @foreach ($isi as $m)
                        <article wire:key="m{{ $m->id }}" class="{{ $m->direction === 'keluar' ? 'saya' : ($m->direction === 'catatan' ? 'catatan' : '') }}">
                            @if ($m->direction !== 'masuk' && $m->user)<b class="erp-kecil">{{ $m->user->name }}@if ($m->direction === 'catatan') <span class="erp-redup">(catatan internal)</span>@endif</b>@endif
                            @if ($m->file)
                                @if (str_starts_with((string) $m->mime, 'image/'))<a href="{{ route('berkas.kotak-masuk', $m->id) }}" target="_blank"><img src="{{ route('berkas.kotak-masuk', $m->id) }}" alt="{{ $m->file_name }}" loading="lazy"></a>
                                @else<a class="erp-tautan" href="{{ route('berkas.kotak-masuk', $m->id) }}" target="_blank">{{ $m->file_name }}</a>@endif
                            @elseif ($m->file_name)<i class="erp-redup">{{ $m->file_name }} (jenis berkas ini tidak disimpan)</i>@endif
                            @if ($m->body)<p>{{ $m->body }}</p>@endif
                            <footer>{{ $m->at->isToday() ? $m->at->format('H:i') : $m->at->format('d/m H:i') }}@if ($m->direction === 'keluar') <span class="{{ $m->status === 'gagal' ? 'erp-buruk' : '' }}">{{ ['antre' => 'Mengirim', 'terkirim' => 'Terkirim', 'sampai' => 'Sampai', 'dibaca' => 'Dibaca', 'gagal' => 'Gagal'][$m->status] ?? '' }}</span>@if ($m->status === 'gagal' && $boleh)<button type="button" wire:click="ulangi({{ $m->id }})">Kirim lagi</button>@endif @endif</footer>
                            @if ($m->error)<small class="erp-buruk">{{ $m->error }}</small>@endif
                        </article>
                    @endforeach
                </div>
                @if ($boleh)
                    @if ($tutup)<p class="erp-kecil erp-awas px-3 pt-2">Sudah lewat 24 jam sejak pesan terakhir pelanggan. WhatsApp hanya mengizinkan pesan template.</p>@endif
                    <form wire:submit="kirim" class="!flex-wrap">
                        <div class="w-full"><textarea class="erp-input" rows="2" wire:model="balasan" maxlength="4000" placeholder="{{ $catatan ? 'Catatan untuk rekan kerja' : 'Tulis balasan' }}" aria-label="Balasan"></textarea>@error('balasan')<p class="erp-kecil erp-buruk">{{ $message }}</p>@enderror</div>
                        <label class="erp-kecil flex items-center gap-1"><input type="checkbox" wire:model.live="catatan"> Catatan internal</label>
                        @if ($cepat->isNotEmpty())<select class="erp-input !w-auto" x-on:change="$event.target.value && $wire.pakai($event.target.value); $event.target.value = ''" aria-label="Balasan cepat"><option value="">Balasan cepat</option>@foreach ($cepat as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach</select>@endif
                        @if ($ai)<button type="button" class="erp-tombol" wire:click="sarankan" wire:loading.attr="disabled" wire:target="sarankan"><span wire:loading.remove wire:target="sarankan">Sarankan balasan</span><span wire:loading wire:target="sarankan">Menulis...</span></button>@endif
                        <button class="erp-tombol utama ml-auto" wire:loading.attr="disabled" wire:target="kirim">{{ $catatan ? 'Simpan catatan' : 'Kirim' }}</button>
                    </form>
                @endif
            @else
                <p class="erp-kosong m-auto">Pilih percakapan di samping.</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
