@extends('publik.dasar')
@section('judul', $a->title) @section('robot', 'index')
@section('menu')<a href="{{ route('bantuan', $c->slug) }}">Semua artikel</a>@endsection
@section('isi')<h1>{{ $a->title }}</h1><article class="erp-bidang erp-isi">{!! \Illuminate\Support\Str::markdown($a->body ?? '', ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</article>@endsection
