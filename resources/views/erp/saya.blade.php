@php
    use App\Support\Rp;
@endphp
<x-filament-panels::page>
    @if (! $e)
        <div class="erp-bidang erp-kosong">Akun Anda belum dihubungkan ke data karyawan. Minta bagian SDM mengisi kolom Pengguna di data karyawan Anda.</div>
    @else
        <div class="grid gap-4 lg:grid-cols-3">
            <section class="erp-bidang erp-isi" x-data="{ tunggu: false, galat: '', absen() { this.galat = ''; this.tunggu = true; const kirim = (a, b) => $wire.absen(a, b).then(() => this.tunggu = false); if (! navigator.geolocation) return kirim(null, null); navigator.geolocation.getCurrentPosition(p => kirim(p.coords.latitude, p.coords.longitude), () => kirim(null, null), { enableHighAccuracy: true, timeout: 10000 }); } }">
                <h2 class="font-semibold">{{ $e->name }}</h2><p class="erp-redup erp-kecil">{{ collect([$e->position?->name, $e->department?->name, $e->shift ? $e->shift->name.' '.$e->shift->starts.'-'.$e->shift->ends : null])->filter()->implode(' · ') }}</p>
                <div class="my-4 grid grid-cols-2 gap-2 text-center"><div class="rounded-lg bg-[var(--erp-dasar)] p-3"><small class="erp-redup">Masuk</small><b class="block text-xl">{{ $hari?->check_in?->format('H:i') ?? '--:--' }}</b></div><div class="rounded-lg bg-[var(--erp-dasar)] p-3"><small class="erp-redup">Pulang</small><b class="block text-xl">{{ $hari?->check_out?->format('H:i') ?? '--:--' }}</b></div></div>
                <button type="button" class="erp-tombol utama w-full" x-on:click="absen()" :disabled="tunggu"><span x-text="tunggu ? 'Membaca lokasi...' : '{{ $hari?->check_in ? 'Absen pulang' : 'Absen masuk' }}'">Absen</span></button>
                @if ($lokasi)<p class="erp-redup erp-kecil mt-2">Lokasi Anda dicek terhadap radius kantor.</p>@endif
                <p class="mt-3 text-sm">Sisa cuti tahun ini: <b>{{ $sisa }} hari</b></p>
            </section>
            <section class="erp-bidang lg:col-span-2"><div class="erp-kepala"><h2>Tugas saya</h2></div>
                @forelse ($tugas as $t)<div class="flex justify-between gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm last:border-0"><span>{{ $t->title }} <span class="erp-redup">{{ $t->project?->name }}</span></span>@if ($t->due_date)<span class="erp-lencana {{ $t->due_date < now()->startOfDay() ? 'buruk' : '' }}">{{ $t->due_date->format('d/m') }}</span>@endif</div>
                @empty<p class="erp-kosong">Tidak ada tugas yang belum selesai.</p>@endforelse
            </section>
            <section class="erp-bidang"><div class="erp-kepala"><h2>Slip gaji</h2></div>
                @forelse ($slip as $s)<div class="flex justify-between gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm last:border-0"><a class="erp-tautan" href="{{ route('cetak.slip', $s) }}" target="_blank">{{ $s->payrollRun->name }}</a><b>{{ Rp::f($s->net) }}</b></div>
                @empty<p class="erp-kosong">Belum ada slip gaji.</p>@endforelse
            </section>
            <section class="erp-bidang"><div class="erp-kepala"><h2>Absensi terakhir</h2></div><div class="erp-gulung"><table class="erp-tabel"><tbody>
                @forelse ($absensi as $a)<tr><td>{{ $a->date->format('d/m/Y') }}</td><td>{{ $a->check_in?->format('H:i') ?? '-' }}</td><td>{{ $a->check_out?->format('H:i') ?? '-' }}</td><td><span class="erp-lencana {{ $a->late_minutes ? 'awas' : '' }}">{{ $a->late_minutes ? 'Telat '.$a->late_minutes.' mnt' : ucfirst($a->status) }}</span></td></tr>
                @empty<tr><td><p class="erp-kosong">Belum ada absensi.</p></td></tr>@endforelse
            </tbody></table></div></section>
            <section class="erp-bidang"><div class="erp-kepala"><h2>Pengajuan saya</h2></div>
                @foreach ($cuti as $c)<div class="flex justify-between gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm"><span>{{ $c->leaveType?->name }}, {{ $c->starts_at->format('d/m') }} s/d {{ $c->ends_at->format('d/m') }}</span><span class="erp-lencana {{ $c->status === 'disetujui' ? 'baik' : ($c->status === 'ditolak' ? 'buruk' : 'awas') }}">{{ ucfirst($c->status) }}</span></div>@endforeach
                @foreach ($klaim as $c)<div class="flex justify-between gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm"><span>{{ $c->description }}, {{ Rp::f($c->total) }}</span><span class="erp-lencana {{ in_array($c->status, ['disetujui', 'dibayar']) ? 'baik' : ($c->status === 'ditolak' ? 'buruk' : 'awas') }}">{{ ucfirst($c->status) }}</span></div>@endforeach
                @if ($cuti->isEmpty() && $klaim->isEmpty())<p class="erp-kosong">Belum ada pengajuan.</p>@endif
            </section>
            @if ($latihan->isNotEmpty())<section class="erp-bidang"><div class="erp-kepala"><h2>Pelatihan</h2></div>@foreach ($latihan as $l)<div class="flex justify-between gap-3 px-4 py-2.5 text-sm"><span>{{ $l->training?->name }}</span><span class="erp-lencana {{ $l->passed ? 'baik' : '' }}">{{ $l->passed ? 'Lulus' : ($l->training?->date?->format('d/m/Y')) }}</span></div>@endforeach</section>@endif
            @if ($umum->isNotEmpty())<section class="erp-bidang lg:col-span-2"><div class="erp-kepala"><h2>Pengumuman</h2></div>@foreach ($umum as $u)<article class="border-b border-[var(--erp-garis)] px-4 py-3 text-sm last:border-0"><h3 class="font-semibold">{{ $u->title }}</h3><p class="mt-1 whitespace-pre-line">{{ $u->body }}</p></article>@endforeach</section>@endif
        </div>
    @endif
</x-filament-panels::page>
