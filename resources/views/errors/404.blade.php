@extends('errors.layout')

@section('title', 'Halaman tidak ditemukan')
@section('code', '404')
@section('eyebrow', 'Halaman tidak ditemukan')
@section('heading', 'Sepertinya kamu tersesat')
@section('message', 'Alamat yang kamu buka mungkin salah, sudah dipindahkan, atau tidak pernah tersedia. Periksa kembali tautan yang digunakan, ya.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
