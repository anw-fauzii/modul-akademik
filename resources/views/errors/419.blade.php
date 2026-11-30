@extends('errors.layout')

@section('title', '419 - Sesi Kedaluwarsa')
@section('code', '419')
@section('badge', 'Status 419 • Sesi Kedaluwarsa')

@section('quote')
Keamanan akun dan integritas sesi adalah prioritas kami dalam memastikan setiap aktivitas kerja Anda tetap terlindungi.
@endsection

@section('quote_author', 'Protokol Keamanan Sesi SSO')

@section('icon')
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
</svg>
@endsection

@section('heading', 'Sesi Telah Berakhir')

@section('description')
{{ isset($exception) && $exception->getMessage() ? $exception->getMessage() : 'Halaman ini berada dalam kondisi tidak aktif cukup lama sehingga token keamanan Anda telah kedaluwarsa.' }}
@endsection

@section('hint_title', 'Perbarui Sesi Kerja')

@section('hint')
Silakan muat ulang halaman untuk memperbarui token keamanan atau masuk ulang melalui akun SSO terpadu Anda.
@endsection

@section('primary_action')
<button type="button" onclick="window.location.reload()" class="w-full py-3.5 px-5 bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-700 hover:to-amber-700 active:scale-[0.99] text-white font-bold rounded-xl shadow-lg shadow-orange-600/30 transition-all duration-200 flex items-center justify-center gap-3 text-sm group cursor-pointer">
    <svg class="w-5 h-5 text-orange-100 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
    </svg>
    <span>Muat Ulang Halaman</span>
    <svg class="w-4 h-4 ml-auto group-hover:translate-x-1 transition-transform shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
    </svg>
</button>
@endsection
