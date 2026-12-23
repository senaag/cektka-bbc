@extends('errors.layout')

@section('title', 'Terjadi kendala di server')
@section('code', isset($exception) && method_exists($exception, 'getStatusCode') ? (string) $exception->getStatusCode() : '5xx')
@section('eyebrow', 'Kendala di server')
@section('heading', 'Maaf, ada kendala di server')
@section('message', 'Kami mengalami kendala saat memproses permintaanmu. Coba beberapa saat lagi. Jika kendala terus berulang, hubungi admin sekolah.')
@section('help', 'Halaman ini tidak menampilkan detail teknis agar data tetap aman.')
