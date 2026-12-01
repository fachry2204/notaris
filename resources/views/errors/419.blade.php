@extends('errors.layout')
@php($home = session()->has('auth_user') ? url('/dashboard') : route('login'))
@section('code', '419')
@section('eyebrow', 'Sesi berakhir')
@section('title', 'Sesi Anda sudah berakhir')
@section('message', 'Demi keamanan, formulir tidak bisa dikirim setelah sesi habis. Muat ulang halaman, lalu coba lagi. Data yang sudah Anda isi biasanya masih ada.')

@section('actions')
    <a class="btn btn-primary" href="{{ $home }}">{{ session()->has('auth_user') ? 'Ke dashboard' : 'Ke halaman masuk' }}</a>
    <button type="button" class="btn btn-line" onclick="history.back()">Kembali</button>
@endsection
