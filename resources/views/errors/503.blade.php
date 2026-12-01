@extends('errors.layout')
@php($home = session()->has('auth_user') ? url('/dashboard') : route('login'))
@section('code', '503')
@section('eyebrow', 'Pemeliharaan')
@section('title', 'Sistem sedang diperbarui')
@section('message', 'Aplikasi sedang dalam pemeliharaan singkat agar tetap aman dan stabil. Silakan coba lagi dalam beberapa menit.')

@section('actions')
    <a class="btn btn-primary" href="{{ $home }}">{{ session()->has('auth_user') ? 'Ke dashboard' : 'Ke halaman masuk' }}</a>
    <button type="button" class="btn btn-line" onclick="history.back()">Kembali</button>
@endsection
