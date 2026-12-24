<x-filament-panels::page>
    @if (! $me)
        <div class="erp-bidang erp-kosong">Akun Anda belum dihubungkan ke data karyawan.</div>
    @elseif ($e)
        @php($sudah = $e->progress ?? [])
        <div><button type="button" class="erp-tombol" wire:click="buka(null)">&larr; Semua kursus</button></div>
        <div class="grid gap-4 lg:grid-cols-[17rem_1fr]">
            <nav class="erp-bidang erp-materi" aria-label="Materi">
                <div class="erp-kepala"><h2>{{ $e->course->name }}</h2></div>
                @foreach ($e->course->lessons as $x)<button type="button" wire:click="lihat({{ $x->id }})" class="{{ ! $kuis && $l?->id === $x->id ? 'aktif' : '' }}"><span aria-hidden="true">{{ in_array($x->id, $sudah, true) ? '✓' : $loop->iteration }}</span>{{ $x->title }}</button>@endforeach
                @if ($adaKuis)<button type="button" wire:click="$set('kuis', true)" class="{{ $kuis ? 'aktif' : '' }}" @disabled(! $siapKuis)><span aria-hidden="true">?</span>Kuis{{ $siapKuis ? '' : ' (selesaikan materi dulu)' }}</button>@endif
            </nav>
            <section class="erp-bidang erp-isi space-y-4">
                @if ($e->status === 'lulus')<p class="erp-baik text-sm font-semibold">Anda lulus dengan nilai {{ $e->score }}. <a class="erp-tautan" href="{{ route('sertifikat', $e->token) }}" target="_blank">Buka sertifikat</a></p>@endif
                @if ($kuis && $siapKuis)
                    @if ($e->status === 'lulus')<p class="erp-redup text-sm">Kuis sudah selesai.</p>
                    @else
                        <form wire:submit="kirimKuis" class="space-y-5">
                            @foreach ($soal as $s)<fieldset wire:key="s{{ $s->id }}"><legend class="mb-2 font-semibold">{{ $loop->iteration }}. {{ $s->question }}</legend><div class="space-y-1.5 text-sm">@foreach (['a', 'b', 'c', 'd'] as $h)@if ($s->{'option_'.$h})<label class="flex items-start gap-2"><input type="radio" class="mt-0.5" wire:model="jawaban.{{ $s->id }}" name="j{{ $s->id }}" value="{{ $h }}">{{ $s->{'option_'.$h} }}</label>@endif @endforeach</div></fieldset>@endforeach
                            <p class="erp-redup erp-kecil">Nilai lulus {{ $e->course->pass_score }}.@if ($e->course->max_attempts) Percobaan {{ $e->attempts }} dari {{ $e->course->max_attempts }}.@endif</p>
                            <button class="erp-tombol utama" wire:loading.attr="disabled">Kirim jawaban</button>
                        </form>
                    @endif
                @elseif ($l)
                    <h2 class="text-lg font-semibold">{{ $l->title }}</h2>
                    @if ($v = \App\Services\CourseService::embed($l->video_url))<iframe class="aspect-video w-full rounded-lg" src="{{ $v }}" title="{{ $l->title }}" allow="fullscreen; picture-in-picture" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
                    @elseif ($l->video_url && str_starts_with($l->video_url, 'http'))<a class="erp-tautan" href="{{ $l->video_url }}" target="_blank" rel="noopener noreferrer">Buka video</a>@endif
                    @if ($l->body)<div class="max-w-prose whitespace-pre-line leading-relaxed">{{ $l->body }}</div>@endif
                    @if ($l->file)<p><a class="erp-tombol" href="{{ route('berkas.materi', $l->id) }}" target="_blank">Buka berkas</a></p>@endif
                    @if (! in_array($l->id, $sudah, true))<button type="button" class="erp-tombol utama" wire:click="selesai({{ $l->id }})" wire:loading.attr="disabled">Selesai, lanjut</button>@endif
                @else<p class="erp-kosong">Kursus ini belum punya materi.</p>@endif
            </section>
        </div>
    @else
        <section class="erp-bidang"><div class="erp-kepala"><h2>Kursus saya</h2></div>
            @forelse ($punya as $x)
                @php($n = $x->course->lessons->count())
                <button type="button" wire:click="buka({{ $x->id }})" class="flex w-full flex-wrap items-center justify-between gap-2 border-b border-[var(--erp-garis)] px-4 py-3 text-left text-sm last:border-0"><span><b>{{ $x->course->name }}</b><small class="erp-redup block">{{ $n ? min($n, count($x->progress ?? [])).' dari '.$n.' materi' : 'Belum ada materi' }}@if ($x->due_at), selesai sebelum {{ $x->due_at->format('d/m/Y') }}@endif</small></span><span class="erp-lencana {{ $x->status === 'lulus' ? 'baik' : ($x->due_at && $x->due_at < now()->startOfDay() ? 'buruk' : 'awas') }}">{{ ['belum' => 'Belum mulai', 'berjalan' => 'Berjalan', 'lulus' => 'Lulus'][$x->status] }}</span></button>
            @empty<p class="erp-kosong">Anda belum mengikuti kursus.</p>@endforelse
        </section>
        @if ($tersedia->isNotEmpty())
            <section class="erp-bidang"><div class="erp-kepala"><h2>Kursus lain</h2></div>@foreach ($tersedia as $x)<div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--erp-garis)] px-4 py-3 text-sm last:border-0"><span><b>{{ $x->name }}</b><small class="erp-redup block">{{ $x->description ?: $x->lessons_count.' materi' }}</small></span><button type="button" class="erp-tombol" wire:click="daftar({{ $x->id }})">Ikuti</button></div>@endforeach</section>
        @endif
    @endif
</x-filament-panels::page>
