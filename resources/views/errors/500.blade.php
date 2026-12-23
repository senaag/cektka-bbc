@extends('errors.layout')

@section('title', 'Terjadi kendala di server')
@section('code', '500')
@section('eyebrow', 'Kendala di server')
@section('heading', 'Maaf, ada kendala di server')
@section('message', 'Kami mengalami kendala saat memproses permintaanmu. Coba beberapa saat lagi. Jika kendala terus berulang, hubungi admin sekolah.')
@section('help', 'Halaman ini tidak menampilkan detail teknis agar data tetap aman.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
