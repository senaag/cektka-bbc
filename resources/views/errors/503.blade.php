@extends('errors.layout')

@section('title', 'Layanan sedang dalam pemeliharaan')
@section('code', '503')
@section('eyebrow', 'Pemeliharaan layanan')
@section('heading', 'Kami sedang melakukan pembaruan')
@section('message', 'Portal sedang dalam pemeliharaan agar tetap aman dan nyaman digunakan. Silakan kembali beberapa saat lagi.')
@section('help', 'Terima kasih sudah menunggu.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
@endsection
