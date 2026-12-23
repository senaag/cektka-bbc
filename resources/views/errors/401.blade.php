@extends('errors.layout')

@section('title', 'Akses perlu diverifikasi')
@section('code', '401')
@section('eyebrow', 'Verifikasi diperlukan')
@section('heading', 'Akses perlu diverifikasi')
@section('message', 'Halaman ini memerlukan verifikasi terlebih dahulu. Silakan mulai dari beranda dan lengkapi identitas yang diminta.')
@section('actions')
    <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
    <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
@endsection
