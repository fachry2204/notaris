@extends('errors.layout')
@php($home = session()->has('auth_user') ? url('/dashboard') : route('login'))
@section('code', '500')
@section('eyebrow', 'Kesalahan server')
@section('title', 'Terjadi kesalahan di server')
@section('message', 'Maaf, permintaan Anda belum dapat diproses. Masalah ini sudah dicatat. Coba lagi beberapa saat; jika terus terjadi, hubungi administrator.')

@section('actions')
    <a class="btn btn-primary" href="{{ $home }}">{{ session()->has('auth_user') ? 'Ke dashboard' : 'Ke halaman masuk' }}</a>
    <button type="button" class="btn btn-line" onclick="history.back()">Kembali</button>
@endsection
