@extends('errors.layout')

@section('title', 'Data tidak dapat diproses')
@section('code', '422')
@section('eyebrow', 'Periksa kembali data')
@section('heading', 'Data yang dikirim belum sesuai')
@section('message', 'Beberapa data tidak dapat diproses. Kembali ke beranda dan periksa kembali isian atau pilihan yang digunakan.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
