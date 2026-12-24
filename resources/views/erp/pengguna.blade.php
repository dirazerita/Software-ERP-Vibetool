<x-filament-panels::page>
    <section class="erp-bidang erp-gulung">
        <table class="erp-tabel"><thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Dua langkah</th><th></th></tr></thead><tbody>
            @foreach ($pengguna as $u)
                <tr wire:key="p{{ $u->id }}"><td><b>{{ $u->name }}</b></td><td>{{ $u->email }}</td>
                    <td><select class="erp-input !w-52" aria-label="Peran {{ $u->name }}" x-on:change="$wire.peran({{ $u->id }}, $event.target.value)">@foreach ($perans as $id => $n)<option value="{{ $id }}" @selected($id == $u->pivot->role_id)>{{ $n }}</option>@endforeach</select></td>
                    <td><span class="erp-lencana {{ $u->app_authentication_secret ? 'baik' : '' }}">{{ $u->app_authentication_secret ? 'Aktif' : 'Belum' }}</span></td>
                    <td class="kanan">@if ($u->id !== auth()->id())<button type="button" class="erp-buruk erp-kecil font-semibold" wire:click="keluarkan({{ $u->id }})" wire:confirm="Keluarkan {{ $u->name }} dari perusahaan ini?">Keluarkan</button>@endif</td></tr>
            @endforeach
        </tbody></table>
    </section>
</x-filament-panels::page>
