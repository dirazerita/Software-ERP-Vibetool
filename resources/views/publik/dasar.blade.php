@php($t = \App\Support\Tenant::get())
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>@yield('judul') - {{ $t?->name }}</title><meta name="robots" content="@yield('robot', 'noindex')"><meta name="referrer" content="no-referrer"><link rel="icon" href="{{ asset('ikon/ikon.svg') }}" type="image/svg+xml">@vite('resources/css/app.css')</head>
<body><header class="pub-atas"><div class="pub-lebar"><span class="pub-nama">@if ($t?->logo)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($t->logo) }}" alt="">@endif{{ $t?->name }}</span><nav class="pub-baris erp-kecil">@yield('menu')</nav></div></header>
<main class="pub-lebar">
@if (session('ok'))<p class="pub-pesan erp-baik" role="status">{{ session('ok') }}</p>@endif
@if (session('galat'))<p class="pub-pesan erp-buruk" role="alert">{{ session('galat') }}</p>@endif
@if ($errors->any())<div class="pub-pesan erp-buruk" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
@yield('isi')
</main><footer><div class="pub-lebar pub-baris erp-kecil erp-redup"><span>{{ collect([$t?->phone, $t?->email, $t?->city])->filter()->implode(' · ') }}</span>@include('bagian.bahasa')@include('bagian.merek')</div></footer></body></html>
