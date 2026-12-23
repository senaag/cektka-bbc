@extends('errors.layout')

@section('title', 'Permintaan tidak dapat diproses')
@section('code', isset($exception) && method_exists($exception, 'getStatusCode') ? (string) $exception->getStatusCode() : '4xx')
@section('eyebrow', 'Kendala permintaan')
@section('heading', 'Permintaan tidak dapat diproses')
@section('message', 'Permintaan yang dikirim tidak dapat diproses. Kembali ke beranda dan gunakan tautan atau formulir yang tersedia.')
