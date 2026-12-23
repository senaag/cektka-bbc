@extends('errors.layout')

@section('title', 'Terlalu banyak percobaan')
@section('code', '429')
@section('eyebrow', 'Beri jeda sebentar')
@section('heading', 'Terlalu banyak percobaan')
@section('message', 'Kamu melakukan terlalu banyak percobaan dalam waktu singkat. Tunggu beberapa saat, lalu coba lagi dengan tenang.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
