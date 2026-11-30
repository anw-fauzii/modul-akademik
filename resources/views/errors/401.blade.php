@extends('errors.layout')

@section('title', '401 - Autentikasi Diperlukan')
@section('code', '401')
@section('badge', 'Status 401 • Belum Terautentikasi')

@section('quote')
Setiap akses yang terverifikasi menjaga keamanan informasi lembaga dan memastikan layanan berjalan tertib bagi seluruh pengguna.
@endsection

@section('quote_author', 'Autentikasi Terpusat SSO')

@section('icon')
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
</svg>
@endsection

@section('heading', 'Autentikasi Diperlukan')

@section('description')
{{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'Anda perlu masuk menggunakan akun Single Sign-On (SSO) terpadu terlebih dahulu untuk mengakses halaman ini.' }}
@endsection

@section('hint_title', 'Masuk dengan Akun Terpadu')

@section('hint')
Silakan login melalui portal SSO Yayasan untuk memverifikasi identitas Anda sebelum melanjutkan ke halaman tujuan.
@endsection

@section('primary_action')
@php
    $loginUrl = url('/');
    try {
        $loginUrl = \Illuminate\Support\Facades\Route::has('sso.login')
            ? route('sso.login')
            : (\Illuminate\Support\Facades\Route::has('login') ? route('login') : url('/'));
    } catch (\Throwable) {
        $loginUrl = url('/');
    }
@endphp
<a href="{{ $loginUrl }}" class="w-full py-3.5 px-5 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-700 hover:to-amber-700 active:scale-[0.99] text-white font-bold rounded-xl shadow-lg shadow-orange-600/30 transition-all duration-200 flex items-center justify-center gap-3 text-sm group">
    <svg class="w-5 h-5 text-orange-100 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
    </svg>
    <span>Login with SSO</span>
    <svg class="w-4 h-4 ml-auto group-hover:translate-x-1 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
    </svg>
</a>
@endsection
