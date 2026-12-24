@extends('layouts.app')
@section('title', 'Cek hasil TKA')
@section('content')
<section class="mx-auto max-w-6xl px-5 pb-16 pt-14 sm:px-8 sm:pt-20"><div class="mx-auto max-w-xl text-center"><p class="mb-4 inline-flex rounded-full bg-[#e8f5e7] px-4 py-2 text-xs font-bold uppercase tracking-[.14em] text-[#17651d]">{{ config('school.level') }} · TKA {{ config('school.tka_year') }}</p><h1 class="text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl">Hasil belajarmu,<br><span class="text-[#00880d]">siap dilihat.</span></h1><p class="mx-auto mt-5 max-w-md text-base leading-7 text-slate-600">Masukkan NISN dan tanggal lahir untuk melihat hasil Tes Kemampuan Akademik secara pribadi.</p></div>
<div class="mx-auto mt-10 max-w-lg rounded-[2rem] border border-[#e2e9e1] bg-white p-6 shadow-[0_20px_60px_-45px_rgba(16,24,32,.4)] sm:p-9"><form method="POST" action="{{ route('results.lookup') }}" class="space-y-5">@csrf
    @if($errors->any())<div role="alert" class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
    <div><label for="nisn" class="mb-2 block text-sm font-bold">NISN</label><input id="nisn" name="nisn" value="{{ old('nisn') }}" inputmode="numeric" autocomplete="off" maxlength="10" pattern="[0-9]{10}" required class="h-14 w-full rounded-xl border border-slate-300 px-4 text-base outline-none focus:border-[#00880d] focus:ring-2 focus:ring-[#00880d]/20" placeholder="10 digit NISN"></div>
    <div><label for="tanggal_lahir" class="mb-2 block text-sm font-bold">Tanggal lahir</label><input id="tanggal_lahir" name="tanggal_lahir" type="date" required class="h-14 w-full rounded-xl border border-slate-300 px-4 text-base outline-none focus:border-[#00880d] focus:ring-2 focus:ring-[#00880d]/20"></div>
    <button class="h-14 w-full rounded-full bg-[#00880d] px-6 font-bold text-white transition hover:bg-[#087719] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#101820]">Lihat nilai <span aria-hidden="true">→</span></button>
</form><p class="mt-5 text-center text-xs leading-5 text-slate-500">Data hanya untuk peserta didik {{ config('school.name') }}. Percobaan pencarian dibatasi demi keamanan.</p></div>
<div class="mx-auto mt-8 max-w-lg rounded-2xl bg-[#e9f1e7] px-5 py-4 text-sm leading-6 text-[#344b36]"><strong>Privasi terjaga.</strong> Hasil hanya ditampilkan setelah verifikasi dan tidak disertakan pada URL.</div>
</section>
@endsection
