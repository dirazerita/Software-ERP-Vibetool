@php($ada = $record->approvals()->with('role', 'user')->get())
@if ($ada->isNotEmpty())
    <section class="erp-bidang"><div class="erp-kepala"><h2>Persetujuan</h2></div>
        @foreach ($ada as $a)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--erp-garis)] px-4 py-2.5 text-sm last:border-0"><span>Tingkat {{ $a->level }}: {{ $a->user?->name ?? $a->role?->name ?? 'Siapa saja' }}@if ($a->note)<br><span class="erp-redup">{{ $a->note }}</span>@endif</span>
                <span class="flex items-center gap-2">@if ($a->status === 'menunggu' && \App\Services\ApprovalService::canDecide($a) && method_exists($this, 'decide'))<button type="button" class="erp-tombol bahaya" wire:click="decide({{ $a->id }}, false)">Tolak</button><button type="button" class="erp-tombol utama" wire:click="decide({{ $a->id }}, true)">Setujui</button>@else<span class="erp-lencana {{ ['disetujui' => 'baik', 'ditolak' => 'buruk', 'menunggu' => 'awas'][$a->status] ?? '' }}">{{ ucfirst($a->status) }}{{ $a->decided_at ? ' '.$a->decided_at->format('d/m H:i') : '' }}</span>@endif</span></div>
        @endforeach
    </section>
@endif
