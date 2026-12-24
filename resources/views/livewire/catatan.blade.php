<section class="erp-bidang erp-tanpa-cetak">
    <div class="erp-tab" role="tablist">
        @foreach (['diskusi' => 'Diskusi '.($diskusi->count() ?: ''), 'aktivitas' => 'Aktivitas '.($kegiatan->whereNull('done_at')->count() ?: ''), 'lampiran' => 'Lampiran '.($lampiran->count() ?: ''), 'jejak' => 'Riwayat perubahan'] as $k => $n)
            <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" class="{{ $tab === $k ? 'aktif' : '' }}" wire:click="$set('tab', '{{ $k }}')">{{ $n }}</button>
        @endforeach
    </div>
    <div class="erp-isi text-sm">
        @if ($tab === 'diskusi')
            <form wire:submit="kirim" class="mb-4"><textarea class="erp-input" rows="2" wire:model="pesan" placeholder="Tulis catatan untuk tim" aria-label="Catatan"></textarea>@error('pesan')<p class="erp-buruk erp-kecil">{{ $message }}</p>@enderror
                <div class="mt-2 flex items-center gap-3"><button class="erp-tombol">Kirim</button>@if ($tiket)<label class="flex items-center gap-2"><input type="checkbox" wire:model="publik"> Kirim juga ke pelanggan</label>@endif</div></form>
            @forelse ($diskusi as $c)
                <div class="mb-3"><b>{{ $c->user?->name ?? $c->author_name ?? 'Pelanggan' }}</b> <span class="erp-redup erp-kecil">{{ $c->created_at->format('d/m/Y H:i') }}{{ $c->is_public ? ' · terlihat pelanggan' : '' }}</span><p class="whitespace-pre-line">{{ $c->body }}</p></div>
            @empty<p class="erp-redup">Belum ada catatan.</p>@endforelse
        @elseif ($tab === 'aktivitas')
            <form wire:submit="jadwalkan" class="mb-4 grid gap-2 md:grid-cols-[9rem_1fr_13rem_auto]"><select class="erp-input" wire:model="aktivitas.kind" aria-label="Jenis">@foreach (\App\Livewire\Catatan::KINDS as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select><input class="erp-input" wire:model="aktivitas.title" placeholder="Apa yang harus dilakukan" aria-label="Kegiatan"><input type="datetime-local" class="erp-input" wire:model="aktivitas.due_at" aria-label="Waktu"><button class="erp-tombol">Jadwalkan</button></form>
            @error('aktivitas.title')<p class="erp-buruk erp-kecil">{{ $message }}</p>@enderror @error('aktivitas.due_at')<p class="erp-buruk erp-kecil">{{ $message }}</p>@enderror
            @forelse ($kegiatan as $a)
                <div class="mb-2 flex items-center gap-3">@if ($a->done_at)<span class="erp-lencana baik">Selesai</span>@else<button type="button" class="erp-tombol !min-h-8 !px-2" wire:click="beres({{ $a->id }})">Selesai?</button>@endif<span>{{ \App\Livewire\Catatan::KINDS[$a->kind] ?? ucfirst($a->kind) }}: {{ $a->title }}<br><span class="erp-kecil {{ ! $a->done_at && $a->due_at && $a->due_at < now() ? 'erp-buruk' : 'erp-redup' }}">{{ $a->due_at?->format('d/m/Y H:i') }}, {{ $a->user?->name }}</span>@if ($a->result)<br><span class="erp-kecil">Hasil: {{ $a->result }}</span>@endif</span></div>
            @empty<p class="erp-redup">Belum ada aktivitas terjadwal.</p>@endforelse
        @elseif ($tab === 'lampiran')
            <label class="erp-tombol mb-3"><span wire:loading.remove wire:target="berkas">Unggah berkas</span><span wire:loading wire:target="berkas">Mengunggah...</span><input type="file" class="sr-only" wire:model="berkas"></label>@error('berkas')<p class="erp-buruk erp-kecil">{{ $message }}</p>@enderror
            @forelse ($lampiran as $a)<div class="mb-2 flex items-center justify-between gap-3"><button type="button" class="erp-tautan text-left" wire:click="unduh({{ $a->id }})">{{ $a->name }}</button><span class="erp-redup erp-kecil">{{ \Illuminate\Support\Number::fileSize($a->size) }}, {{ $a->user?->name }} <button type="button" class="erp-buruk ml-2" wire:click="hapusBerkas({{ $a->id }})" wire:confirm="Hapus berkas ini?">Hapus</button></span></div>
            @empty<p class="erp-redup">Belum ada lampiran.</p>@endforelse
        @else
            @forelse ($jejak as $j)<details class="mb-2"><summary class="cursor-pointer"><b>{{ $j->user?->name ?? 'Sistem' }}</b> {{ $j->event }} <span class="erp-redup erp-kecil">{{ $j->created_at->format('d/m/Y H:i') }}</span></summary>@include('erp.audit', ['log' => $j])</details>
            @empty<p class="erp-redup">Belum ada perubahan tercatat.</p>@endforelse
        @endif
    </div>
</section>
