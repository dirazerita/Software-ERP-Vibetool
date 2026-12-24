<x-filament-panels::page>
    @if (! $siap)
        <p class="erp-bidang erp-isi">Agen AI memakai kunci API Claude milik perusahaan Anda. Isi dulu di Pengaturan > Perusahaan > Integrasi.</p>
    @endif
    <div class="erp-obrolan erp-bidang {{ $aktif ? 'terbuka' : '' }}" @if ($daftar->whereIn('status', ['antre', 'jalan'])->isNotEmpty()) wire:poll.4s.visible @endif>
        <aside>
            @forelse ($daftar as $t)
                <button type="button" wire:key="t{{ $t->id }}" wire:click="pilih({{ $t->id }})" class="{{ $aktif?->id === $t->id ? 'aktif' : '' }}">
                    <span class="min-w-0 flex-1"><b class="block truncate">{{ $t->title }}</b><small class="erp-redup block">{{ \App\Services\AgentService::KINDS[$t->kind] }}</small><small class="{{ ['gagal' => 'erp-buruk', 'usulan' => 'erp-awas', 'selesai' => 'erp-baik'][$t->status] ?? 'erp-redup' }}">{{ \App\Services\AgentService::STATUS[$t->status] }}</small></span>
                    <small class="erp-redup">{{ $t->created_at->format('d/m H:i') }}</small>
                </button>
            @empty
                <p class="erp-kosong">Belum ada tugas. Mulai dari tombol di atas.</p>
            @endforelse
        </aside>
        <section class="overflow-y-auto">
            @if ($aktif)
                <header><button type="button" class="erp-tombol lg:!hidden" wire:click="pilih(null)" aria-label="Kembali ke daftar">&larr;</button><div class="min-w-0 flex-1"><h2 class="truncate font-semibold">{{ $aktif->title }}</h2><p class="erp-redup erp-kecil">{{ \App\Services\AgentService::STATUS[$aktif->status] }}@if ($aktif->source === 'email') · dari email {{ $aktif->conversation?->name }}@endif</p></div>
                    @if ($aktif->status === 'gagal')<button type="button" class="erp-tombol" wire:click="ulangi">Coba lagi</button>@endif</header>
                <div class="erp-isi space-y-4">
                    @if ($aktif->error)<p class="erp-buruk">{{ $aktif->error }}</p>@endif
                    @if (in_array($aktif->status, ['antre', 'jalan'], true))<p class="erp-redup">Sedang dikerjakan. Anda boleh membuka layar lain.</p>@endif
                    @if ($aktif->notes)<p class="whitespace-pre-line">{{ $aktif->notes }}</p>@endif
                    @if ($aktif->files)<p class="flex flex-wrap gap-3">@foreach ($aktif->files as $i => $f)<a class="erp-tautan" target="_blank" href="{{ route('berkas.agen', [$aktif->id, $i]) }}">{{ $f['nama'] }}</a>@endforeach</p>@endif
                    @foreach ($aktif->proposal['usulan'] ?? [] as $i => $u)
                        <article class="erp-bidang erp-isi space-y-2" wire:key="u{{ $aktif->id }}-{{ $i }}">
                            @if ($u['jenis'] === 'dokumen')
                                @php($n = collect($u['lines'])->sum(fn ($l) => $l['qty'] * $l['price'] * (1 - $l['discount'] / 100)))
                                <h3 class="font-semibold">{{ \App\Services\DocumentService::label($u['tipe']) }}@if ($u['mitra']) · {{ $u['mitra'] }}@endif</h3>
                                <p class="erp-redup erp-kecil">{{ collect([$u['reference'], \Carbon\Carbon::parse($u['date'])->format('d/m/Y')])->filter()->implode(' · ') }}</p>
                                @if ($u['peringatan'])<ul class="erp-awas erp-kecil list-disc ps-5">@foreach ($u['peringatan'] as $w)<li>{{ $w }}</li>@endforeach</ul>@endif
                                <div class="overflow-x-auto"><table class="erp-tabel"><thead><tr><th>Barang</th><th class="angka">Jumlah</th><th class="angka">Harga</th><th class="angka">Subtotal</th></tr></thead><tbody>@foreach ($u['lines'] as $l)<tr><td>{{ $l['description'] }}@if (! $l['product_id']) <span class="erp-lencana awas">Belum cocok</span>@endif</td><td class="angka">{{ \App\Support\Rp::n($l['qty']) }}</td><td class="angka">{{ \App\Support\Rp::f($l['price']) }}</td><td class="angka">{{ \App\Support\Rp::f($l['qty'] * $l['price'] * (1 - $l['discount'] / 100)) }}</td></tr>@endforeach</tbody><tfoot><tr><td colspan="3">Jumlah sebelum pajak dan biaya lain</td><td class="angka">{{ \App\Support\Rp::f($n) }}</td></tr></tfoot></table></div>
                            @elseif ($u['jenis'] === 'pesan')
                                <h3 class="font-semibold">{{ $u['kanal'] === 'email' ? 'Email' : 'WhatsApp' }} · {{ $u['mitra'] }}</h3><p class="erp-redup erp-kecil">{{ collect([$u['tujuan'], $u['judul']])->filter()->implode(' · ') }}</p><p class="whitespace-pre-line">{{ $u['isi'] }}</p>
                            @else
                                <h3 class="font-semibold">{{ $u['judul'] }}</h3><p class="erp-redup erp-kecil">Tugas untuk {{ \Carbon\Carbon::parse($u['tanggal'])->format('d/m/Y') }}</p>@if ($u['catatan'])<p class="whitespace-pre-line">{{ $u['catatan'] }}</p>@endif
                            @endif
                            @if ($u['status'] === 'menunggu')
                                <div class="flex flex-wrap gap-2">{{ ($this->{['dokumen' => 'setujuDokumenAction', 'pesan' => 'setujuPesanAction', 'tugas' => 'setujuTugasAction'][$u['jenis']]})(['ke' => $i]) }}{{ ($this->tolakAction)(['ke' => $i]) }}</div>
                            @elseif ($u['status'] === 'ditolak')<p class="erp-redup">Ditolak</p>
                            @else<p class="erp-baik">Sudah dibuat: @if ($u['jenis'] === 'dokumen' && ($d = \App\Models\Document::find($u['hasil']['id'])))<a class="erp-tautan" href="{{ \App\Erp\DocumentResource::link($d) }}">{{ $d->number }}</a>@else{{ $u['hasil']['label'] ?? '' }}@endif</p>@endif
                        </article>
                    @endforeach
                </div>
            @else
                <p class="erp-kosong m-auto">Agen membaca faktur pemasok, menyusun pesanan dari pesan pelanggan, dan mengerjakan tugas seperti menyiapkan pengingat tagihan. Semua hasilnya menunggu persetujuan Anda.</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
