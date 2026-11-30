@extends('errors.layout')

@section('title', '402 - Otorisasi Layanan Diperlukan')
@section('code', '402')
@section('badge', 'Status 402 • Akses Layanan')

@section('quote')
Pengelolaan layanan digital yang tertata mendukung keberlanjutan operasional dan pemanfaatan sistem secara optimal.
@endsection

@section('quote_author', 'Portal Layanan Terpadu SSO')

@section('icon')
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
</svg>
@endsection

@section('heading', 'Layanan Belum Diaktifkan')

@section('description')
{{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'Fitur atau layanan ini memerlukan aktivasi akses tambahan sebelum dapat digunakan.' }}
@endsection

@section('hint_title', 'Konfirmasi Aktivasi Layanan')

@section('hint')
Silakan hubungi tim Admin IT atau pengelola sistem yayasan untuk memeriksa status otorisasi layanan pada akun Anda.
@endsection

