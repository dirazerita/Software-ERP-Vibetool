@php
    $teks = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : ($v === null || $v === '' ? '(kosong)' : \Illuminate\Support\Str::limit((string) $v, 200));
@endphp
<div class="erp-gulung"><table class="erp-tabel"><thead><tr><th>Kolom</th>@if ($log->event === 'diubah')<th>Sebelum</th><th>Sesudah</th>@else<th>Isi</th>@endif</tr></thead><tbody>
    @foreach ($log->changes ?? [] as $k => $v)
        @if ($log->event === 'diubah')<tr><td>{{ $k }}</td><td>{{ is_array($v) ? $teks($v[0] ?? null) : '' }}</td><td>{{ is_array($v) ? $teks($v[1] ?? null) : $teks($v) }}</td></tr>
        @elseif ($v !== null && ! in_array($k, ['id', 'company_id', 'created_at', 'updated_at']))<tr><td>{{ $k }}</td><td>{{ $teks($v) }}</td></tr>@endif
    @endforeach
</tbody></table></div>
