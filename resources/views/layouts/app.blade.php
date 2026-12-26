<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title', 'Portal Hasil TKA') · {{ config('school.name') }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#f5f7f4] text-[#101820] antialiased">
@php $displayTkaYear = $tkaYear ?? config('school.tka_year'); $isAdmin = (bool) session('is_admin', false); @endphp
@if(app()->environment('local'))<div class="bg-amber-100 px-4 py-2 text-center text-xs font-bold text-amber-950">MODE LOKAL · Pastikan data sudah diverifikasi sebelum publikasi.</div>@endif
<header class="border-b border-[#dce4dc] bg-white"><div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2 px-5 py-4 sm:px-8">
    <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-3" aria-label="Beranda {{ config('school.name') }}"><span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#00880d] text-lg font-extrabold text-white">BB</span><span class="min-w-0"><strong class="block truncate text-sm font-extrabold tracking-wide">{{ config('school.name') }}</strong><span class="block truncate text-xs text-slate-500">Portal Hasil TKA {{ $displayTkaYear }}</span></span></a>
    <nav class="flex shrink-0 items-center gap-1 sm:gap-2" aria-label="Navigasi utama"><a href="{{ route('recap.index') }}" class="rounded-full px-4 py-3 text-sm font-semibold text-[#101820] hover:bg-[#f1f4f0] focus-visible:outline-2 focus-visible:outline-offset-2">Rekap sekolah</a>@if($isAdmin)<a href="{{ route('admin.dashboard') }}" class="rounded-full bg-[#e8f5e7] px-4 py-3 text-sm font-bold text-[#17651d] hover:bg-[#d7eed5] focus-visible:outline-2 focus-visible:outline-offset-2">Dashboard admin</a>@endif</nav>
</div></header>
<main>@yield('content')</main>
<footer class="mt-16 bg-[#101820] text-white"><div class="mx-auto flex max-w-6xl flex-col gap-3 px-5 py-8 text-sm sm:flex-row sm:items-center sm:justify-between sm:px-8"><span class="font-semibold">{{ config('school.name') }}</span><span class="text-white/70">Data berdasarkan DKHTKA sekolah · TKA {{ $displayTkaYear }}</span>@if($isAdmin)<a href="{{ route('admin.dashboard') }}" class="min-h-11 inline-flex items-center text-white/70 hover:text-white">Dashboard admin</a>@else<a href="{{ route('admin.login') }}" class="min-h-11 inline-flex items-center text-white/70 hover:text-white">Login admin</a>@endif</div></footer>
</body></html>
