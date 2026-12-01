@extends('errors.layout')
@php($home = session()->has('auth_user') ? url('/dashboard') : route('login'))
@section('code', '404')
@section('eyebrow', 'Halaman tidak ditemukan')
@section('title', 'Halaman yang Anda cari tidak ada')
@section('message', 'Alamat yang dibuka mungkin salah ketik, sudah dipindahkan, atau berkas yang dimaksud sudah dihapus.')

@section('actions')
    <a class="btn btn-primary" href="{{ $home }}">{{ session()->has('auth_user') ? 'Ke dashboard' : 'Ke halaman masuk' }}</a>
    <button type="button" class="btn btn-line" onclick="history.back()">Kembali</button>
@endsection
