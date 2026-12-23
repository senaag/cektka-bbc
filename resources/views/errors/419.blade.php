@extends('errors.layout')

@section('title', 'Sesi telah kedaluwarsa')
@section('code', '419')
@section('eyebrow', 'Sesi berakhir')
@section('heading', 'Sesi kamu sudah kedaluwarsa')
@section('message', 'Demi keamanan, sesi formulir sudah berakhir. Kembali ke beranda, lalu ulangi langkah yang tadi kamu lakukan.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
@endsection
