@extends('errors.layout')

@section('title', 'Permintaan tidak didukung')
@section('code', '405')
@section('eyebrow', 'Permintaan tidak didukung')
@section('heading', 'Halaman tidak dapat dibuka dengan cara itu')
@section('message', 'Permintaan ini tidak sesuai dengan cara halaman seharusnya digunakan. Kembali ke beranda dan gunakan tombol atau formulir yang tersedia.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
