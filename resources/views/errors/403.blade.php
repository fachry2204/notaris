@extends('errors.layout')
@php($home = session()->has('auth_user') ? url('/dashboard') : route('login'))
@php($generic = ['', 'Forbidden', 'Not Found', 'Server Error', 'Service Unavailable', 'Page Expired', 'Too Many Requests', 'Unauthorized', 'This action is unauthorized.'])
@section('code', '403')
@section('eyebrow', 'Akses dibatasi')
@section('title', 'Anda tidak punya akses ke halaman ini')
@section('message', 'Halaman ini hanya tersedia untuk peran tertentu. Jika menurut Anda ini keliru, minta administrator memeriksa hak akses akun Anda.')
@if(!in_array($exception->getMessage(), $generic, true))@section('detail'){{ $exception->getMessage() }}@endsection @endif
@section('actions')
    <a class="btn btn-primary" href="{{ $home }}">{{ session()->has('auth_user') ? 'Ke dashboard' : 'Ke halaman masuk' }}</a>
    <button type="button" class="btn btn-line" onclick="history.back()">Kembali</button>
@endsection
