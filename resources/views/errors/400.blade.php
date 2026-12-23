@extends('errors.layout')

@section('title', 'Permintaan tidak valid')
@section('code', '400')
@section('eyebrow', 'Permintaan tidak valid')
@section('heading', 'Permintaan tidak dapat diproses')
@section('message', 'Ada bagian dari permintaan yang tidak sesuai. Kembali ke beranda dan coba lakukan langkahnya sekali lagi.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
