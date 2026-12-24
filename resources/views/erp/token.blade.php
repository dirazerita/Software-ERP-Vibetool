<x-filament-panels::page>
    <div class="space-y-4">
        @if ($baru)
            <div class="erp-bidang erp-isi" style="border-color:var(--erp-awas)"><p class="font-semibold">Salin sekarang. Token ini tidak akan ditampilkan lagi.</p><code class="mt-2 block break-all rounded-lg bg-[var(--erp-dasar)] p-3 text-sm">{{ $baru }}</code></div>
        @endif
        <section class="erp-bidang erp-gulung"><table class="erp-tabel"><thead><tr><th>Nama</th><th>Pemilik</th><th>Hak</th><th>Terakhir dipakai</th><th>Berlaku sampai</th><th></th></tr></thead><tbody>
            @forelse ($tokens as $t)<tr><td><b>{{ $t->name }}</b></td><td>{{ $t->user?->name }}</td><td>{{ in_array('tulis', $t->abilities ?? []) ? 'Baca dan tulis' : 'Baca' }}</td><td>{{ $t->last_used_at?->format('d/m/Y H:i') ?? 'Belum pernah' }}</td><td>{{ $t->expires_at?->format('d/m/Y') ?? 'Tanpa batas' }}</td><td class="kanan"><button type="button" class="erp-buruk erp-kecil font-semibold" wire:click="cabut({{ $t->id }})" wire:confirm="Cabut token ini? Aplikasi yang memakainya akan berhenti terhubung.">Cabut</button></td></tr>
            @empty<tr><td colspan="6"><p class="erp-kosong">Belum ada token. Buat satu untuk menghubungkan aplikasi lain.</p></td></tr>@endforelse
        </tbody></table></section>
        <section class="erp-bidang erp-isi space-y-2 text-sm"><h2 class="font-semibold">Cara memakai</h2><p>Alamat dasar <code>{{ url('/api/v1') }}</code>, dengan header <code>Authorization: Bearer TOKEN</code>. Hak akses mengikuti peran pemilik token.</p>
            <pre class="overflow-x-auto rounded-lg bg-[var(--erp-dasar)] p-3 text-xs">GET  /api/v1/produk?cari=kopi&amp;halaman=1
GET  /api/v1/stok
POST /api/v1/dokumen/pesanan_jual
     {"partner_id": 1, "lines": [{"product_id": 2, "qty": 3}], "posting": true}</pre><p>Daftar lengkapnya ada di <code>docs/api.md</code> di repo.</p></section>
    </div>
</x-filament-panels::page>
