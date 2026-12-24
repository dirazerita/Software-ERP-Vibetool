@php($S = \App\Services\StudioService::class)
<div class="space-y-4">
    <p class="erp-redup erp-kecil">{{ $r->number }} · {{ $r->created_at->format('d/m/Y H:i') }} · {{ $r->user?->name ?? ($r->source === 'formulir' ? 'Formulir umum' : 'API') }}@if ($r->status) <span class="erp-lencana">{{ $r->status }}</span>@endif</p>
    @foreach (collect($m->fields)->groupBy(fn ($f) => $f['bagian'] ?? '') as $bagian => $isi)
        <section class="erp-bidang erp-isi">@if ($bagian !== '')<h3 class="font-semibold mb-2">{{ $bagian }}</h3>@endif
            <dl class="grid gap-3 sm:grid-cols-2">
                @foreach ($isi as $f)@php($v = $r->data[$f['key']] ?? null)
                    <div class="{{ $f['lebar'] || $f['jenis'] === 'tabel' ? 'sm:col-span-2' : '' }}"><dt class="erp-redup erp-kecil">{{ $f['label'] }}</dt><dd class="whitespace-pre-line break-words">@if ($f['jenis'] === 'tabel')<div class="overflow-x-auto"><table class="erp-tabel"><thead><tr>@foreach ($f['kolom'] as $c)<th class="{{ in_array($c['jenis'], $S::NUMERIC, true) ? 'angka' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>@foreach ($v ?? [] as $row)<tr>@foreach ($f['kolom'] as $c)<td class="{{ in_array($c['jenis'], $S::NUMERIC, true) ? 'angka' : '' }}">{{ $S::show($c, $row[$c['key']] ?? null) }}</td>@endforeach</tr>@endforeach</tbody></table></div>@elseif ($v && $f['jenis'] === 'foto')<a href="{{ route('berkas.studio', [$r->id, $f['key']]) }}" target="_blank"><img class="max-h-60 rounded-lg" src="{{ route('berkas.studio', [$r->id, $f['key']]) }}" alt="{{ $f['label'] }}" loading="lazy"></a>@elseif ($v && $f['jenis'] === 'berkas')<a class="erp-tautan" href="{{ route('berkas.studio', [$r->id, $f['key']]) }}" target="_blank">Buka berkas</a>@else{{ $S::show($f, $v) ?: '-' }}@endif</dd></div>
                @endforeach
            </dl>
        </section>
    @endforeach
</div>
