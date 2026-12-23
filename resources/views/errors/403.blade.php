@extends('errors.layout')

@section('title', 'Akses dibatasi')
@section('code', '403')
@section('eyebrow', 'Akses dibatasi')
@section('heading', 'Halaman ini tidak tersedia untukmu')
@section('message', 'Kamu tidak memiliki izin untuk membuka halaman ini. Jika kamu siswa, mulai dari beranda untuk memeriksa hasil TKA dengan NISN dan tanggal lahir.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
