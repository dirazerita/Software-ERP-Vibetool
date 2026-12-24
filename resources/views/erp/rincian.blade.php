<x-filament-panels::page>
    <div class="space-y-4">
        <section class="erp-bidang"><dl class="erp-rinci erp-isi">@foreach ($this->rows() as $r)<div class="{{ $r['lebar'] ? 'lebar' : '' }}"><dt>{{ $r['label'] }}</dt><dd>{{ $r['nilai'] }}</dd></div>@endforeach</dl></section>
        @if ($extra = $this->extra())@include($extra, ['r' => $this->record])@endif
        @foreach ($this->tables() as $t)
            <section class="erp-bidang"><div class="erp-kepala"><h2>{{ $t['judul'] }}</h2></div><div class="erp-gulung"><table class="erp-tabel"><thead><tr>@foreach ($t['kolom'] as $i => $k)<th class="{{ $t['kanan'][$i] ? 'kanan' : '' }}">{{ $k }}</th>@endforeach</tr></thead><tbody>@foreach ($t['baris'] as $b)<tr>@foreach ($b as $i => $v)<td class="{{ $t['kanan'][$i] ? 'kanan' : '' }}">{{ $v }}</td>@endforeach</tr>@endforeach</tbody></table></div></section>
        @endforeach
        @if ($this->record instanceof \App\Models\BaseModel)
            @include('bagian.setuju', ['record' => $this->record])
            <livewire:catatan :kelas="$this->record::class" :nomor="$this->record->id" :modul="$this->getResource()::permModule()" />
        @endif
    </div>
</x-filament-panels::page>
