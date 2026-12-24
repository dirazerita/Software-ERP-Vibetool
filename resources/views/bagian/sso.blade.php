@php($tombol = \App\Services\SsoService::buttons())
@if (session('galat_sso'))<p class="erp-buruk text-sm" role="alert">{{ session('galat_sso') }}</p>@endif
@if ($tombol)
    <div class="mt-4 space-y-2">
        <p class="erp-redup erp-kecil text-center">atau</p>
        @foreach ($tombol as $k => $nama)<a class="erp-tombol w-full justify-center" href="{{ route('sso', $k) }}">Masuk dengan {{ $nama }}</a>@endforeach
    </div>
@endif
