@extends('errors.layout')
@php($home = session()->has('auth_user') ? url('/dashboard') : route('login'))
@section('code', '429')
@section('eyebrow', 'Terlalu banyak permintaan')
@section('title', 'Tunggu sebentar sebelum mencoba lagi')
@section('message', 'Terlalu banyak permintaan dalam waktu singkat. Tunggu beberapa menit, lalu buka kembali halaman ini.')

@section('actions')
    <a class="btn btn-primary" href="{{ $home }}">{{ session()->has('auth_user') ? 'Ke dashboard' : 'Ke halaman masuk' }}</a>
    <button type="button" class="btn btn-line" onclick="history.back()">Kembali</button>
@endsection
